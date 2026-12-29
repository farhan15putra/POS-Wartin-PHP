export const ROLE_LABELS = {
  owner: 'Owner',
  admin: 'Admin',
  kasir: 'Kasir',
  'staf-gudang': 'Staf Gudang',
}

const cashierAccess = ['kasir', 'menu', 'diskon', 'riwayat', 'profil']
const warehouseAccess = ['stok', 'barang-masuk', 'stok-opname', 'profil']
const adminAccess = [...new Set([...cashierAccess, ...warehouseAccess, 'kategori', 'pengguna', 'pengaturan'])]

export const ROLE_ACCESS = {
  owner: ['dashboard', ...adminAccess],
  admin: adminAccess,
  kasir: cashierAccess,
  'staf-gudang': warehouseAccess,
}

export const ROLE_DEFAULT_ROUTE = {
  owner: 'dashboard',
  admin: 'menu',
  kasir: 'kasir',
  'staf-gudang': 'stok',
}

export const ROLE_INFO = {
  owner: {
    username: 'owner',
    icon: 'account_balance_wallet',
    tagline: 'Keuangan dan seluruh toko',
    description: 'Dashboard keuangan, seluruh operasional, akun, dan pengaturan toko.',
    access: ['Dashboard keuangan', 'Kasir', 'Menu', 'Stok', 'Riwayat', 'Akun', 'Pengaturan'],
  },
  admin: {
    username: 'admin',
    icon: 'admin_panel_settings',
    tagline: 'Operasional dan karyawan',
    description: 'Kelola operasional toko dan akun karyawan, tanpa dashboard keuangan owner.',
    access: ['Kasir', 'Menu', 'Stok', 'Riwayat', 'Karyawan', 'Pengaturan'],
  },
  kasir: {
    username: 'kasir',
    icon: 'point_of_sale',
    tagline: 'Fokus transaksi',
    description: 'Buka kasir, cek menu, promo, dan riwayat transaksi.',
    access: ['Kasir', 'Menu', 'Promo', 'Riwayat'],
  },
  'staf-gudang': {
    username: 'staf-gudang',
    icon: 'inventory_2',
    tagline: 'Fokus stok',
    description: 'Pantau bahan, barang masuk, dan hitung opname.',
    access: ['Stok', 'Barang masuk', 'Opname'],
  },
}
