<?php

namespace App\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SalesController
{
    private const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    public function __construct(private AuthController $auth) {}

    public static function history()
    {
        return DB::table('transactions')->orderByDesc('id')->select('id', 'time', 'date', 'customer', 'cashier', 'method', 'items', 'total', 'status');
    }

    private static function date($now): string
    {
        return $now->format('d').' '.self::MONTHS[$now->month - 1].' '.$now->year;
    }

    private static function dateKey(string $date): ?string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) return $date;
        if (!preg_match('/^(\d{1,2})\s+(\S+)\s+(\d{4})$/D', trim($date), $match)) return null;
        $month = array_search(ucfirst(strtolower($match[2])), self::MONTHS, true);
        return $month === false ? null : sprintf('%s-%02d-%02d', $match[3], $month + 1, $match[1]);
    }

    public function create(Request $request)
    {
        $receipt = ApiRequest::body($request);
        $method = $receipt->method ?? null;
        abort_unless(is_array($receipt->items ?? null) && $receipt->items && in_array($method, ['cash', 'qris', 'transfer'], true),
            400, 'Pesanan atau metode pembayaran tidak valid.');
        $created = DB::transaction(function () use ($request, $receipt, $method) {
            $actor = $this->auth->requireUser($request, 'admin', 'kasir');
            $products = InventoryController::products()->keyBy('id');
            $tea = DB::table('ingredients')->where('code', 'BHK-019')->where('stock', '>', 0)->exists();
            $lines = [];
            $subtotal = $menuTotal = $quantity = 0;
            foreach ($receipt->items as $item) {
                $product = is_int($item->id ?? null) ? $products->get($item->id) : null;
                // ponytail: stok bahan baru dipetakan untuk teh; pakai resep lengkap saat data tersedia.
                abort_unless($product && $product->available && $product->stock > 0
                    && ($tea || !in_array($product->sku, ['MNM-001', 'MNM-002'], true)),
                    400, ($product->name ?? 'Menu').' tidak tersedia.');
                $qty = $item->qty ?? null;
                abort_unless(is_int($qty) && $qty > 0 && $qty <= 2147483647, 400, 'Jumlah item tidak valid.');
                $extra = 0;
                $selections = $item->selections ?? null;
                abort_if($selections !== null && !is_object($selections), 400, 'Pilihan varian tidak valid.');
                foreach ($product->groups as $group) {
                    $options = $group->options ?? [];
                    $selected = $selections->{$group->id} ?? array_values(array_map(fn ($o) => $o->id,
                        array_filter($options, fn ($o) => ($o->isDefault ?? false) === true)));
                    $ids = is_array($selected) ? $selected : [$selected];
                    abort_if((($group->required ?? false) && !$ids) || (($group->type ?? '') === 'single' && count($ids) > 1),
                        400, 'Pilihan varian tidak valid.');
                    $choices = array_column($options, null, 'id');
                    $seen = [];
                    foreach ($ids as $choice) {
                        abort_unless((is_string($choice) || is_int($choice)) && isset($choices[$choice]) && !isset($seen[$choice]),
                            400, 'Pilihan varian tidak valid.');
                        $seen[$choice] = true;
                        $extra += ApiRequest::number($choices[$choice]->extraPrice ?? null);
                    }
                }
                abort_if($extra != ApiRequest::number($item->extra ?? null), 400, 'Harga tambahan berubah. Pilih ulang varian menu.');
                $price = $product->price;
                $base = floor($price * (1 - min(100, max(0, $product->promoPercent)) / 100) + 0.5);
                $unit = $base + $extra;
                $originalUnit = $price + $extra;
                $gross = $originalUnit * $qty;
                $net = $unit * $qty;
                $lines[] = [$product, $base, $gross, $net, $qty, [...(array) $item,
                    'name' => $product->name, 'unit' => $unit, 'originalUnit' => $originalUnit,
                    'originalTotal' => $gross, 'total' => $net, 'itemDiscount' => $gross - $net,
                    'summary' => ApiRequest::text($item->summary ?? null), 'note' => ApiRequest::text($item->note ?? null)]];
                $subtotal += $gross;
                $menuTotal += $net;
                $quantity += $qty;
            }
            $promoCode = ApiRequest::text($receipt->promoCode ?? null);
            $promoDiscount = 0;
            if ($promoCode !== '') {
                $promo = InventoryController::discounts()->first(fn ($row) => $row->code === $promoCode);
                abort_unless($promo && $promo->active && $menuTotal >= $promo->min,
                    400, 'Promo tidak aktif atau minimum belanja belum terpenuhi.');
                $scope = mb_strtolower($promo->scope);
                $eligibleGross = $eligibleNet = 0;
                $rate = min(100, max(0, $promo->value));
                foreach ($lines as [$product, $base, $gross, $net, $qty]) {
                    if (!in_array($scope, ['semua menu', mb_strtolower($product->name), mb_strtolower($product->category)], true)) continue;
                    $eligibleGross += $gross;
                    $eligibleNet += $net;
                    $promoDiscount += max(0, floor($product->price * $rate / 100 + 0.5) - ($product->price - $base)) * $qty;
                }
                if ($promo->type === 'amount') $promoDiscount = max(0, min($promo->value, $eligibleGross) - ($eligibleGross - $eligibleNet));
            }
            $total = $promoCode === '' ? $menuTotal : max(0, $menuTotal - $promoDiscount);
            $discount = $subtotal - $total;
            foreach (['total' => $total, 'subtotal' => $subtotal, 'discount' => $discount] as $key => $value) {
                abort_unless(is_finite($value) && abs($value) <= 9007199254740991
                    && is_numeric($receipt->$key ?? null) && $receipt->$key == $value,
                    400, 'Harga berubah. Periksa pesanan sebelum membayar kembali.');
            }
            $cash = $receipt->cash ?? null;
            abort_if($method === 'cash' && ((!is_int($cash) && !is_float($cash)) || !is_finite($cash) || $cash < $total),
                400, 'Uang diterima kurang dari total pembayaran.');

            $last = 0;
            foreach (DB::table('transactions')->select('id')->cursor() as $row) {
                if (preg_match('/^TRX-(\d+)(?:-|$)/', $row->id, $match)) $last = max($last, (int) $match[1]);
            }
            $id = sprintf('TRX-%04d', $last + 1);
            $now = now('Asia/Jakarta');
            $code = '#'.$id;
            $date = self::date($now);
            $time = $now->format('H:i').' WIB';
            $orderLabel = ApiRequest::text($receipt->orderLabel ?? null);
            $methodLabel = ApiRequest::text($receipt->methodLabel ?? null, $method);
            $stored = [...(array) $receipt, 'code' => $code, 'date' => $date, 'time' => $time,
                'cashier' => $actor->name, 'items' => array_column($lines, 5), 'methodLabel' => $methodLabel,
                'orderLabel' => $orderLabel, 'subtotal' => $subtotal, 'discount' => $discount, 'total' => $total,
                'menuDiscount' => $subtotal - $menuTotal, 'promoDiscount' => $promoDiscount,
                'cash' => $method === 'cash' ? $cash : 0, 'change' => $method === 'cash' ? $cash - $total : 0];
            DB::table('transactions')->insert(['id' => $id, 'date' => $date, 'time' => $time, 'customer' => $orderLabel,
                'cashier' => $actor->name, 'method' => $methodLabel, 'items' => $quantity, 'total' => (int) round($total),
                'status' => 'Lunas', 'receipt_json' => json_encode($stored, JSON_THROW_ON_ERROR), 'created_at' => $now->toISOString()]);
            DB::table('meta')->upsert(['key' => 'order_number', 'value' => (string) ($last + 2)], ['key'], ['value']);
            return compact('id', 'code', 'promoCode');
        });
        return response()->json($created, 201);
    }

    public function status(Request $request, string $id): array
    {
        $this->auth->requireUser($request, 'admin', 'kasir');
        $status = ApiRequest::body($request)->status ?? null;
        abort_unless(in_array($status, ['Lunas', 'Belum Lunas', 'Dibatalkan'], true), 400, 'Status tidak dikenal.');
        DB::table('transactions')->where('id', $id)->update(['status' => $status]);
        return ['ok' => true];
    }

    private function findReceipt(string $id): ?array
    {
        $row = DB::table('transactions')->find($id);
        if (!$row) return null;
        $receipt = json_decode($row->receipt_json);
        if (is_array($receipt->items ?? null)) return [...(array) $receipt, 'status' => $row->status];
        return ['code' => '#'.$row->id, 'date' => $row->date, 'time' => $row->time, 'orderLabel' => $row->customer,
            'cashier' => $row->cashier, 'items' => [], 'subtotal' => $row->total, 'discount' => 0, 'total' => $row->total,
            'method' => $row->method, 'methodLabel' => $row->method, 'cash' => 0, 'change' => 0,
            'summaryOnly' => true, 'status' => $row->status];
    }

    public function receipt(Request $request, string $id): array
    {
        $this->auth->requireUser($request, 'admin', 'kasir');
        $receipt = $this->findReceipt($id);
        abort_if($receipt === null, 404, 'Transaksi tidak ditemukan.');
        return ['receipt' => $receipt];
    }

    public function print(Request $request, string $id)
    {
        $this->auth->requireUser($request, 'admin', 'kasir');
        $receipt = $this->findReceipt($id);
        if (!$receipt) return response('Struk tidak ditemukan.', 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        return response()->view('receipt', [
            'receipt' => $receipt, 'settings' => InventoryController::settings(),
            'text' => fn ($value) => is_scalar($value) ? (string) $value : '',
            'rupiah' => fn ($value) => 'Rp '.number_format(ApiRequest::number($value), 0, ',', '.'),
        ], 200, ['Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; script-src 'unsafe-inline'; frame-ancestors 'none'"]);
    }

    public function summary(Request $request): array
    {
        $this->auth->requireUser($request, 'admin', 'kasir');
        $date = self::date(now('Asia/Jakarta'));
        $today = DB::table('transactions')->where('date', $date)->selectRaw("COUNT(*) AS count, COALESCE(SUM(CASE WHEN status = 'Lunas' THEN total END), 0) AS revenue")->first();
        return ['date' => $date, 'revenue' => $today->revenue, 'count' => $today->count,
            'unpaid' => DB::table('transactions')->where('status', 'Belum Lunas')->count(),
            'recent' => DB::table('transactions')->orderByDesc('id')->limit(3)->get(['id', 'customer', 'total', 'status', 'time'])];
    }

    public function finance(Request $request): array
    {
        $this->auth->requireUser($request, 'owner');
        $today = now('Asia/Jakarta')->format('Y-m-d');
        $empty = ['revenue' => 0, 'purchases' => 0, 'paidCount' => 0, 'unpaid' => 0, 'cancelledCount' => 0];
        $days = [$today => $empty];
        foreach (DB::table('transactions')->select('date', 'total', 'status')->cursor() as $row) {
            if (!($date = self::dateKey($row->date))) continue;
            $days[$date] ??= $empty;
            if ($row->status === 'Lunas') {
                $days[$date]['revenue'] += $row->total;
                $days[$date]['paidCount']++;
            } elseif ($row->status === 'Belum Lunas') {
                $days[$date]['unpaid'] += $row->total;
            } elseif ($row->status === 'Dibatalkan') {
                $days[$date]['cancelledCount']++;
            }
        }
        foreach (DB::table('incoming')->where('status', 'Diterima')->select('date', 'total')->cursor() as $row) {
            if (!($date = self::dateKey($row->date))) continue;
            $days[$date] ??= $empty;
            $days[$date]['purchases'] += $row->total;
        }
        krsort($days);
        foreach ($days as $date => &$day) $day = ['date' => $date, ...$day, 'balance' => $day['revenue'] - $day['purchases']];
        return ['today' => $days[$today], 'history' => array_values($days)];
    }
}
