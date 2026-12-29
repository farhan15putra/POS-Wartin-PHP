<?php

namespace App\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class InventoryController
{
    private const SETTINGS = [
        'store_name' => 'SOKIN WARTIN', 'store_badge' => 'F&B POS', 'store_tagline' => 'Point of Sale System',
        'store_address' => 'Jl. Melati No. 12, Bandung', 'store_phone' => '0812-3456-7890',
        'store_footer' => 'Terima kasih atas kunjungan Anda',
    ];

    private const COLUMNS = [
        'products' => ['id', 'sku', 'name', 'category', 'price', 'promo_percent as promo', 'promo_percent as promoPercent', 'available', 'stock', 'image', 'groups_json'],
        'categories' => ['id', 'label', 'icon'],
        'discounts' => ['id', 'code', 'name', 'type', 'value', 'scope', 'min_amount as min', 'active', 'period', 'usage'],
        'ingredients' => ['id', 'code', 'name', 'category', 'unit', 'stock', 'min_stock as min', 'status', 'updated', 'updated_time as updatedTime'],
        'incoming' => ['id', 'date', 'supplier', 'items', 'total', 'status', 'invoice'],
    ];

    public function __construct(private AuthController $auth) {}

    public static function products()
    {
        return self::read('products')->each(function ($row) {
            $row->available = (bool) $row->available;
            $row->groups = json_decode($row->groups_json ?: '[]', false, 512, JSON_THROW_ON_ERROR);
            unset($row->groups_json);
        });
    }

    public static function discounts()
    {
        return self::read('discounts')->each(function ($row) { $row->active = (bool) $row->active; });
    }

    private static function read(string $table)
    {
        return DB::table($table)->orderBy('sort_order')->orderBy('id')->get(self::COLUMNS[$table]);
    }

    public function bootstrap(Request $request): array
    {
        $role = $this->auth->requireUser($request)->role;
        $sales = $role !== 'staf-gudang';
        $inventory = $role !== 'kasir';
        $meta = $inventory ? DB::table('opname_meta')->first(['code', 'officer', 'started']) : null;
        return [
            'settings' => self::settings(), 'products' => $sales ? self::products() : [],
            'categories' => $sales ? self::read('categories') : [], 'discounts' => $sales ? self::discounts() : [],
            'ingredients' => $inventory ? self::read('ingredients') : DB::table('ingredients')->selectRaw('code, CASE WHEN stock > 0 THEN 1 ELSE 0 END AS stock')->get(),
            'incoming' => $inventory ? self::read('incoming') : [],
            'opname' => [...['code' => '', 'officer' => '', 'started' => ''], ...(array) $meta,
                'rows' => $inventory ? DB::table('opname_rows')->orderBy('id')->get() : []],
            'transactions' => $sales ? SalesController::history()->get() : [],
            ...($sales ? ['orderNumber' => (int) DB::table('meta')->where('key', 'order_number')->value('value') ?: 42] : []),
            'fetchedAt' => now('UTC')->toISOString(),
        ];
    }

    private function collectionRow(string $name, object $item): array
    {
        $text = fn ($key, $fallback = '') => ApiRequest::text($item->$key ?? null, $fallback);
        $num = fn ($key) => ApiRequest::number($item->$key ?? null);
        $id = $item->id ?? null;
        abort_unless((is_string($id) || is_int($id)) && trim((string) $id) !== '', 400, 'ID item wajib diisi.');
        if (in_array($name, ['categories', 'incoming'], true)) {
            $id = (string) $id;
        } else {
            $id = filter_var($id, FILTER_VALIDATE_INT);
            abort_if($id === false, 400, 'ID item harus bilangan bulat.');
        }
        return ['id' => $id, ...match ($name) {
            'products' => ['sku' => $text('sku'), 'name' => $text('name'), 'category' => $text('category', 'makanan'),
                'price' => $num('price'), 'promo_percent' => ApiRequest::number($item->promo ?? $item->promoPercent ?? null),
                'available' => (int) (($item->available ?? true) !== false), 'stock' => $num('stock'),
                'image' => $text('image'), 'groups_json' => $this->groups($item->groups ?? [])],
            'categories' => ['label' => $text('label'), 'icon' => $text('icon', 'restaurant')],
            'discounts' => ['code' => $text('code'), 'name' => $text('name'), 'type' => $text('type', 'percent'),
                'value' => $num('value'), 'scope' => $text('scope', 'Semua Menu'), 'min_amount' => $num('min'),
                'active' => (int) (bool) ($item->active ?? false), 'period' => $text('period'), 'usage' => $num('usage')],
            'ingredients' => ['code' => $text('code'), 'name' => $text('name'), 'category' => $text('category'),
                'unit' => $text('unit'), 'stock' => $num('stock'), 'min_stock' => $num('min'), 'status' => $text('status', 'aman'),
                'updated' => $text('updated'), 'updated_time' => $text('updatedTime')],
            'incoming' => ['date' => $text('date'), 'supplier' => $text('supplier'), 'items' => $num('items'),
                'total' => $num('total'), 'status' => $text('status', 'Diterima'), 'invoice' => $text('invoice')],
            'opname_rows' => ['code' => $text('code'), 'name' => $text('name'), 'unit' => $text('unit'),
                'system' => $num('system'), 'physical' => $num('physical'), 'note' => $text('note')],
        }];
    }

    private function groups(mixed $groups): string
    {
        abort_unless(is_array($groups), 400, 'Format varian produk tidak valid.');
        foreach ($groups as $group) {
            abort_unless(is_object($group) && is_string($group->id ?? null) && is_array($group->options ?? null), 400, 'Format varian produk tidak valid.');
            foreach ($group->options as $option) {
                abort_unless(is_object($option) && is_string($option->id ?? null), 400, 'Format varian produk tidak valid.');
            }
        }
        return json_encode($groups, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    private function rows(string $name, array $items): array
    {
        $rows = $seen = [];
        foreach ($items as $index => $item) {
            $row = $this->collectionRow($name, $item);
            abort_if(isset($seen[$row['id']]), 400, 'ID item tidak boleh ganda.');
            $seen[$row['id']] = true;
            $rows[] = $name === 'opname_rows' ? $row : [...$row, 'sort_order' => $index];
        }
        return $rows;
    }

    private function replace(string $table, array $rows): void
    {
        DB::table($table)->delete();
        foreach (array_chunk($rows, 80) as $batch) DB::table($table)->insert($batch);
    }

    public function saveCollection(Request $request, string $name): array
    {
        abort_unless(isset(self::COLUMNS[$name]), 404, 'Endpoint tidak ditemukan.');
        $this->auth->requireUser($request, ... (in_array($name, ['ingredients', 'incoming'], true) ? ['admin', 'staf-gudang'] : ['admin']));
        $rows = $this->rows($name, ApiRequest::list(ApiRequest::body($request)->items ?? null, 'items'));
        DB::transaction(fn () => $this->replace($name, $rows));
        return ['ok' => true, 'count' => count($rows)];
    }

    public function availability(Request $request, int $id): array
    {
        $this->auth->requireUser($request, 'admin', 'kasir');
        $available = ApiRequest::body($request)->available ?? null;
        abort_unless(is_bool($available), 400, 'Ketersediaan menu tidak valid.');
        DB::table('products')->where('id', $id)->update(['available' => (int) $available]);
        return ['ok' => true];
    }

    public function opname(Request $request): array
    {
        $this->auth->requireUser($request, 'admin', 'staf-gudang');
        $items = ApiRequest::list(ApiRequest::body($request)->rows ?? null, 'rows');
        $rows = $this->rows('opname_rows', $items);
        DB::transaction(function () use ($items, $rows) {
            $seen = [];
            foreach ($rows as $index => $row) {
                $physical = $items[$index]->physical ?? null;
                abort_unless(is_numeric($physical) && is_finite((float) $physical) && $physical >= 0, 400, 'Stok fisik tidak valid.');
                $code = $row['code'];
                abort_if($code === '' || isset($seen[$code]), 400, 'Kode bahan stok opname kosong atau ganda.');
                $seen[$code] = true;
                $stock = $row['physical'];
                DB::update("UPDATE ingredients SET stock = ?, status = CASE WHEN CAST(? AS REAL) <= 0 THEN 'habis'
                    WHEN CAST(? AS REAL) < min_stock THEN 'menipis' ELSE 'aman' END WHERE code = ?",
                    [$stock, $stock, $stock, $code]);
            }
            $this->replace('opname_rows', $rows);
        });
        return ['ok' => true];
    }

    public static function settings(): array
    {
        return [...self::SETTINGS, ...DB::table('settings')->pluck('value', 'key')->all()];
    }

    public function getSettings(Request $request): array
    {
        $this->auth->requireUser($request, 'admin');
        return ['settings' => self::settings()];
    }

    public function putSettings(Request $request): array
    {
        $this->auth->requireUser($request, 'admin');
        $body = ApiRequest::body($request);
        $values = $body->settings ?? $body;
        abort_unless(is_object($values), 400, 'Format pengaturan tidak valid.');
        $rows = [];
        foreach (array_intersect_key((array) $values, self::SETTINGS) as $key => $value) {
            abort_unless($value === null || is_scalar($value), 400, 'Nilai pengaturan tidak valid.');
            $rows[] = ['key' => $key, 'value' => is_bool($value) ? ($value ? 'true' : 'false') : (string) $value];
        }
        if ($rows) DB::table('settings')->upsert($rows, ['key'], ['value']);
        return ['ok' => true, 'settings' => self::settings()];
    }
}
