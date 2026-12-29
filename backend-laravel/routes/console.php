<?php

use App\Http\AuthController;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

Artisan::command('wartin:init', function () {
    $dir = config('wartin.directory');
    $file = DB::connection()->getConfig('database');
    $demo = config('wartin.demo');
    $store = config('wartin.store');
    File::ensureDirectoryExists($dir, 0700);
    $samePath = fn ($a, $b) => $a && $b && (PHP_OS_FAMILY === 'Windows' ? strcasecmp($a, $b) === 0 : $a === $b);
    if ($demo && ($samePath(realpath($dir), realpath($store)) || $samePath(realpath($file), realpath($store.'/wartin.sqlite')))) {
        $this->error('Database demo tidak boleh memakai database toko.');
        return 1;
    }
    File::ensureDirectoryExists(storage_path('framework/views'));
    if (!is_file($file) && !touch($file)) throw new RuntimeException('Database SQLite tidak bisa dibuat.');
    $existing = Schema::hasTable('users');
    $password = (string) env('WARTIN_OWNER_PASSWORD', '');
    if (!$existing && !$demo && mb_strlen($password) < 8) {
        $this->error('Database toko baru memerlukan WARTIN_OWNER_PASSWORD (minimal 8 karakter).');
        return 1;
    }
    if ($existing) {
        $backupDir = $dir.'/backups';
        File::ensureDirectoryExists($backupDir, 0700);
        $backup = $backupDir.'/wartin-laravel-'.now('UTC')->format('Y-m-d\TH-i-s-u\Z').'.sqlite';
        DB::statement('VACUUM INTO ?', [$backup]);
        $backups = glob($backupDir.'/wartin-laravel-*.sqlite') ?: [];
        rsort($backups);
        foreach (array_slice($backups, 7) as $old) File::delete($old);
    }
    DB::transaction(function () use ($demo, $password) {
        $fresh = !Schema::hasTable('users');
        DB::unprepared(file_get_contents(database_path('schema.sql')));
        if (!Schema::hasColumn('users', 'active')) {
            DB::statement('ALTER TABLE users ADD COLUMN active INTEGER NOT NULL DEFAULT 1');
        }
        if ($fresh) {
            if ($demo) {
                foreach (json_decode(file_get_contents(database_path('demo.json')), true, 512, JSON_THROW_ON_ERROR) as $table => $rows) {
                    DB::table($table)->insert($rows);
                }
            }
            foreach ($demo ? AuthController::ROLES : ['owner' => 'Owner'] as $role => $name) {
                DB::table('users')->insert(['username' => $role, 'created_at' => now('UTC')->toISOString(),
                    ...AuthController::identity($name, $role), ...AuthController::password($demo ? 'wartin123' : $password)]);
            }
            DB::table('meta')->insert(['key' => 'seeded_at', 'value' => now('UTC')->toISOString()]);
        }
        if (!DB::table('meta')->where('key', 'separate_owner_role')->exists()) {
            if (!DB::table('users')->where('role', 'owner')->where('active', 1)->exists()) {
                DB::update("UPDATE users SET role = 'owner', role_label = 'Owner', terminal = 'Terminal Owner'
                    WHERE id = (SELECT id FROM users WHERE role = 'admin' AND active = 1 ORDER BY id LIMIT 1)");
            }
            DB::table('users')->where('role', 'admin')->update(['role_label' => 'Admin']);
            DB::table('meta')->insert(['key' => 'separate_owner_role', 'value' => '1']);
        }
    });
    $this->info('SQLite siap: '.$file);
    return 0;
});
