<?php

namespace App\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Cookie;

final class AuthController
{
    public const ROLES = ['owner' => 'Owner', 'admin' => 'Admin', 'kasir' => 'Kasir', 'staf-gudang' => 'Staf Gudang'];

    public static function password(string $password, ?string $salt = null): array
    {
        $salt ??= bin2hex(random_bytes(16));
        // Keep Node's N=16384, r=8, p=1 and use the stored hex salt as text.
        return ['salt' => $salt, 'password_hash' => bin2hex(sodium_crypto_pwhash_scryptsalsa208sha256(
            64, $password, $salt, 524288, 16777216,
        ))];
    }

    private static function verifies(string $password, object $user): bool
    {
        return strlen($user->salt) === 32 && hash_equals($user->password_hash, self::password($password, $user->salt)['password_hash']);
    }

    private function cookieName(): string
    {
        return config('wartin.demo') ? 'wartin_demo_session' : 'wartin_session';
    }

    private function cookie(Request $request, string $token = '', int $expires = 1): Cookie
    {
        return new Cookie($this->cookieName(), $token, $expires, '/', null,
            $request->isSecure() || config('wartin.secure_cookie'), true, false, Cookie::SAMESITE_STRICT);
    }

    private function tokenHash(Request $request): ?string
    {
        $token = $request->cookie($this->cookieName(), '');
        return is_string($token) && preg_match('/\A[a-f0-9]{64}\z/', $token) ? hash('sha256', $token) : null;
    }

    private function current(Request $request): ?object
    {
        $token = $this->tokenHash($request);
        return $token === null ? null : DB::table('wartin_sessions as s')->join('users as u', 'u.id', '=', 's.user_id')
            ->where('s.token_hash', $token)->where('s.expires', '>', time())->where('u.active', 1)->first(['u.*']);
    }

    public function requireUser(Request $request, string ...$roles): object
    {
        $user = $this->current($request);
        abort_if($user === null, 401, 'Sesi berakhir. Silakan masuk lagi.');
        abort_unless(isset(self::ROLES[$user->role]) && (!$roles || $user->role === 'owner' || in_array($user->role, $roles, true)),
            403, 'Akses tidak diizinkan untuk akun ini.');
        return $user;
    }

    private function profile(?object $user): ?array
    {
        return $user === null ? null : ['name' => $user->name, 'role' => $user->role,
            'roleLabel' => $user->role === 'owner' ? 'Owner' : $user->role_label,
            'initials' => $user->initials, 'terminal' => $user->terminal, 'active' => (bool) $user->active];
    }

    public function me(Request $request): array
    {
        return ['user' => $this->profile($this->current($request))];
    }

    public function login(Request $request)
    {
        $body = ApiRequest::body($request);
        $key = 'wartin-login:'.$request->ip();
        abort_if(RateLimiter::tooManyAttempts($key, 5), 429, 'Terlalu banyak percobaan masuk. Coba lagi dalam 15 menit.');
        $role = $body->role ?? null;
        abort_if(property_exists($body, 'role') && (!is_string($role) || !isset(self::ROLES[$role])),
            400, 'Peran tidak valid. Pilih salah satu peran yang tersedia.');
        $username = mb_strtolower(trim(ApiRequest::text($body->username ?? null)));
        $password = ApiRequest::text($body->password ?? null);
        $row = DB::table('users')->whereRaw('lower(username) = ?', [$username])->first();
        if (!$row || !$row->active || !self::verifies($password, $row)) {
            RateLimiter::hit($key, 900);
            abort(401, 'Username atau kata sandi salah.');
        }
        abort_if($role !== null && $role !== $row->role, 403, 'Peran akun tidak cocok. Pilih tombol sesuai peran akun Anda.');
        RateLimiter::clear($key);
        $token = bin2hex(random_bytes(32));
        $expires = time() + 28800;
        DB::transaction(function () use ($request, $row, $token, $expires) {
            $fresh = DB::table('users')->where('id', $row->id)->where('active', 1)->first();
            abort_if(!$fresh || $fresh->password_hash !== $row->password_hash || $fresh->role !== $row->role,
                401, 'Username atau kata sandi salah.');
            DB::table('wartin_sessions')->where('expires', '<=', time())->delete();
            $this->forget($request);
            DB::table('wartin_sessions')->insert(['token_hash' => hash('sha256', $token), 'user_id' => $row->id, 'expires' => $expires]);
        });
        return response()->json(['user' => $this->profile($row)])->withCookie($this->cookie($request, $token, $expires));
    }

    private function forget(Request $request): void
    {
        if ($token = $this->tokenHash($request)) DB::table('wartin_sessions')->where('token_hash', $token)->delete();
    }

    public function logout(Request $request)
    {
        $this->forget($request);
        return response()->json(['ok' => true])->withCookie($this->cookie($request));
    }

    public function changePassword(Request $request)
    {
        $body = ApiRequest::body($request);
        $user = $this->requireUser($request);
        abort_unless(self::verifies(ApiRequest::text($body->current ?? null), $user), 400, 'Kata sandi saat ini salah.');
        $next = ApiRequest::text($body->next ?? null);
        abort_if(mb_strlen($next) < 8, 400, 'Kata sandi baru minimal 8 karakter.');
        $fields = self::password($next);
        DB::transaction(function () use ($user, $fields) {
            $updated = DB::table('users')->where('id', $user->id)->where('active', 1)->where('password_hash', $user->password_hash)->update($fields);
            abort_unless($updated, 401, 'Sesi berakhir. Silakan masuk lagi.');
            $this->revoke($user->id);
        });
        return response()->json(['ok' => true])->withCookie($this->cookie($request));
    }

    private function revoke(int $id): void
    {
        DB::table('wartin_sessions')->where('user_id', $id)->delete();
    }

    private function users()
    {
        return DB::table('users')->orderBy('id')->get(['id', 'username', 'name', 'role', 'role_label as roleLabel', 'initials', 'terminal', 'active'])
            ->map(function ($row) { $row->active = (bool) $row->active; return $row; });
    }

    public function index(Request $request): array
    {
        $this->requireUser($request, 'admin');
        return ['users' => $this->users()];
    }

    public static function identity(string $name, string $role): array
    {
        $label = self::ROLES[$role];
        $words = array_slice(preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY), 0, 2);
        $initials = mb_strtoupper(implode('', array_map(fn ($word) => mb_substr($word, 0, 1), $words)));
        return ['name' => $name, 'role' => $role, 'role_label' => $label,
            'initials' => $initials ?: 'US', 'terminal' => 'Terminal '.$label];
    }

    public function create(Request $request)
    {
        $actor = $this->requireUser($request, 'admin');
        $body = ApiRequest::body($request);
        $username = mb_strtolower(trim(ApiRequest::text($body->username ?? null)));
        $name = trim(ApiRequest::text($body->name ?? null));
        $role = ApiRequest::text($body->role ?? null);
        $password = ApiRequest::text($body->password ?? null);
        abort_if($username === '' || $name === '' || !isset(self::ROLES[$role]), 400, 'Username, nama, dan role wajib diisi.');
        $this->protectOwner($actor, $role);
        abort_if(mb_strlen($password) < 8, 400, 'Kata sandi minimal 8 karakter.');
        DB::transaction(function () use ($username, $name, $role, $password) {
            abort_if(DB::table('users')->whereRaw('lower(username) = ?', [$username])->exists(), 400, 'Username sudah dipakai.');
            DB::table('users')->insert(['username' => $username, 'created_at' => now('UTC')->toISOString(),
                ...self::identity($name, $role), ...self::password($password)]);
        });
        return response()->json(['ok' => true, 'users' => $this->users()], 201);
    }

    private function protectOwner(object $actor, string ...$roles): void
    {
        abort_if($actor->role !== 'owner' && in_array('owner', $roles, true), 403, 'Hanya owner yang dapat mengelola akun owner.');
    }

    private function edit(Request $request, int $id, bool $toggle): array
    {
        return DB::transaction(function () use ($request, $id, $toggle) {
            $actor = $this->requireUser($request, 'admin');
            $row = DB::table('users')->find($id);
            abort_if(!$row, 404, 'Akun tidak ditemukan.');
            $body = $toggle ? new \stdClass : ApiRequest::body($request);
            $role = $body->role ?? $row->role;
            abort_unless(is_string($role) && isset(self::ROLES[$role]), 400, 'Peran tidak valid.');
            $this->protectOwner($actor, $row->role, $role);
            abort_if(isset($body->active) && !is_bool($body->active), 400, 'Status akun tidak valid.');
            $active = $toggle ? !$row->active : ($body->active ?? (bool) $row->active);
            abort_if($row->role === 'owner' && $row->active && (!$active || $role !== 'owner')
                && !DB::table('users')->where('role', 'owner')->where('active', 1)->where('id', '!=', $id)->exists(),
                400, 'Minimal harus ada satu Owner yang aktif.');
            $password = ApiRequest::text($body->password ?? null);
            abort_if($password !== '' && mb_strlen($password) < 8, 400, 'Kata sandi minimal 8 karakter.');
            $name = trim(ApiRequest::text($body->name ?? null));
            DB::table('users')->where('id', $id)->update([
                ...($toggle ? [] : self::identity($name !== '' ? $name : $row->name, $role)),
                'active' => (int) $active, ...($password !== '' ? self::password($password) : []),
            ]);
            if (!$active || $password !== '') $this->revoke($id);
            return $toggle ? ['ok' => true, 'active' => $active] : ['ok' => true, 'users' => $this->users()];
        });
    }

    public function update(Request $request, int $id): array { return $this->edit($request, $id, false); }
    public function toggle(Request $request, int $id): array { return $this->edit($request, $id, true); }
}
