# KostKu (PWEB Edition)

Platform manajemen hunian & kos lokal berbasis **PHP 8 + MySQL/MariaDB**, dilengkapi manajemen usaha kost, kamar, properti kamar, pemesanan online, penghuni, dan tagihan sewa bulanan.

## Menjalankan Secara Lokal + Cloudflare Tunnel

1. Import `kostku_pweb.sql` ke MySQL/MariaDB (`kostku_pweb`), lalu sesuaikan `koneksi.php` bila diperlukan (`schema.php` otomatis melakukan upgrade skema ke versi 7).
2. Jalankan server PHP:
   ```bash
   php -S 127.0.0.1:8090
   ```
3. Ekspos melalui Cloudflare Tunnel:
   ```bash
   cloudflared tunnel --url http://127.0.0.1:8090
   ```
   Atau gunakan named tunnel (`cloudflared tunnel run <nama-tunnel>`).
