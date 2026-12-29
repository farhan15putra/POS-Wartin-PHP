<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Struk {{ $text($receipt['code'] ?? '') }} | POS Wartin</title>
  <style>
    body{margin:0;background:#f3f4ec;color:#17332c;font-family:system-ui,sans-serif;padding:24px}
    .toolbar{max-width:300px;margin:0 auto 16px;display:flex;gap:8px}
    button{flex:1;min-height:44px;border:0;border-radius:10px;background:#1e6b4f;color:white;cursor:pointer}
    .receipt{max-width:300px;margin:0 auto;background:white;padding:20px;font:12px/1.6 ui-monospace,monospace;color:#111;overflow-wrap:anywhere}
    .center{text-align:center}.bold{font-weight:700}.line{border-top:1px dashed #111;margin:10px 0}
    .row{display:flex;justify-content:space-between;gap:8px}.note{font-size:10px;padding-left:12px;font-style:italic}
    @media print{body{background:white;padding:0}.toolbar{display:none}.receipt{max-width:none}}
  </style>
</head>
<body>
<div class="toolbar"><button type="button" onclick="window.print()">Cetak struk</button><button type="button" onclick="window.close()">Tutup</button></div>
<main class="receipt">
  <p class="center bold">*** {{ $settings['store_name'] }} {{ $settings['store_badge'] }} ***</p>
  <p class="center">{{ $settings['store_address'] }}</p>
  <p class="center">Telp: {{ $settings['store_phone'] }}</p>
  <div class="line"></div>
  <div class="row"><span>No: {{ $text($receipt['code'] ?? '') }}</span><span>{{ $text($receipt['time'] ?? '') }}</span></div>
  <div class="row"><span>Kasir: {{ $text($receipt['cashier'] ?? '') }}</span><span>{{ $text($receipt['date'] ?? '') }}</span></div>
  <div class="row"><span>Pesanan</span><span>{{ $text($receipt['orderLabel'] ?? '') }}</span></div>
  <div class="line"></div>
  @foreach ($receipt['items'] as $item)
    <div class="row"><span>{{ $text($item->qty ?? '') }}x {{ $text($item->name ?? '') }}</span><span>{{ $rupiah($item->total ?? 0) }}</span></div>
    @if (!empty($item->summary)) <div class="note">({{ $text($item->summary) }})</div> @endif
    @if (!empty($item->note)) <div class="note">* {{ $text($item->note) }}</div> @endif
  @endforeach
  <div class="line"></div>
  <div class="row"><span>Subtotal</span><span>{{ $rupiah($receipt['subtotal'] ?? 0) }}</span></div>
  <div class="row"><span>Diskon</span><span>{{ $rupiah($receipt['discount'] ?? 0) }}</span></div>
  <div class="row bold"><span>TOTAL</span><span>{{ $rupiah($receipt['total'] ?? 0) }}</span></div>
  <div class="line"></div>
  <div class="row"><span>Bayar ({{ $text($receipt['methodLabel'] ?? '') }})</span><span>{{ $rupiah(($receipt['cash'] ?? 0) ?: ($receipt['total'] ?? 0)) }}</span></div>
  @if (!empty($receipt['cash'])) <div class="row"><span>Kembali</span><span>{{ $rupiah($receipt['change'] ?? 0) }}</span></div> @endif
  <p class="center">{{ $settings['store_footer'] }}</p>
</main>
</body>
</html>
