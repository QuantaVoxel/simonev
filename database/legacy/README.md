# Arsip Skrip SQL Lama (`legacy-baseline`)

Direktori ini berisi salinan arsip skrip SQL dari aplikasi prosedural lama (`git tag legacy-baseline`) semata-mata sebagai referensi historis:

- `database.sql` — Skema SQL prosedural awal sebelum migrasi MVC.
- `migrasi_wajib.sql` — Skrip penambahan kolom `wajib` pada `rk_item`.
- `data_contoh_fkrtl.sql` — Data contoh FKRTL versi lama.

> **Penting**: Skrip di folder ini **tidak dieksekusi** oleh aplikasi PHP MVC v1 dan dilindungi dari akses HTTP langsung oleh `.htaccess` root. Manajemen skema aktif menggunakan migrasi terversi di `database/migrations/` dan seeder di `database/seeders/`.
