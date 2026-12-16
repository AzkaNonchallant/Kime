# LIFETRACK — Catatan Keputusan (ADR ringkas)

Dokumen ini mencatat deviasi dan keputusan yang disepakati antara brief produk dan kondisi repository.
Brief versi 1.0 menjadi acuan perilaku; repository menjadi acuan nama teknis.

## 1. Nama tabel dan kolom — pertahankan bahasa Inggris

**Keputusan:** tabel tetap `users`, `tasks`, `task_categories`, `activities`, `activity_logs`, `wallets`, `transactions`, `wallet_mutations`, dst. Foreign key tetap `user_id`.

**Alasan:** migration sudah terpasang dan dipakai seluruh model, controller, dan test. Rename massal berisiko tanpa nilai produk langsung.

**Deviasi dari brief:** brief §7 meminta `pengguna`, `tugas`, `kegiatan`, `dompet`, `transaksi`, dan `pengguna_id`. Deviasi ini disetujui pemilik produk.

**Konsekuensi:** kontrak API memakai nama domain bahasa Inggris yang konsisten dengan brief (`tasks`, `activities`, `wallets`, `transactions`).

## 2. Nilai enum — bahasa Inggris

**Keputusan:** nilai di database dan API memakai enum bahasa Inggris sesuai brief §6.

| Domain | Nilai |
|---|---|
| Task status | `pending`, `in_progress`, `completed`, `cancelled` |
| Task priority | `low`, `normal`, `high`, `urgent` |
| Activity log status | `success`, `failed`, `not_evaluated`, `skipped` |
| Activity frequency | `daily`, `weekly` |
| Transaction type | `income`, `expense`, `transfer` |
| Training session status | `scheduled`, `completed`, `skipped`, `rest_day` |
| Transaction status | `confirmed`, `pending`, `reversed` |
| Transaction import status | `pending`, `confirmed`, `rejected` |

Diterapkan lewat PHP enum di `app/Enums` dan cast Eloquent, sehingga nilai di luar daftar ditolak sebelum menyentuh database.

## 3. Base path `/api/v1`

**Keputusan:** seluruh endpoint berada di `/api/v1` (`apiPrefix: 'api/v1'` di `bootstrap/app.php`).

Endpoint lama `/api/*` tidak dipertahankan karena belum ada klien produksi.

## 4. Format error tunggal

Semua error API memakai amplop:

```json
{ "code": "validation_error", "message": "...", "errors": { "field": ["..."] } }
```

Kode yang dipakai: `validation_error` (422), `unauthenticated` (401), `forbidden` (403), `not_found` (404), `conflict` (409), `too_many_requests` (429).

## 5. Zona waktu

- `users.time_zone` menyimpan identifier IANA, default `Asia/Jakarta`.
- Timestamp kejadian disimpan UTC, dikembalikan ke klien dalam zona waktu pengguna.
- Tanggal murni (`activity_logs.date`, `training_sessions.scheduled_date`) disimpan sebagai `DATE` dan tidak dikonversi.

## 6. Aturan finance yang ditegakkan

- `income` menambah saldo dompet, `expense` mengurangi, `transfer` memindahkan dana dengan dua mutasi.
- Mutasi dan transaksi dibuat dalam satu `DB::transaction`.
- Nominal memakai `DECIMAL(15,2)`; validasi memakai aturan `decimal`.
- Transfer antar dompet dengan mata uang berbeda ditolak.
- Transaksi `confirmed` tidak dapat dihapus; koreksi lewat `POST /transactions/{id}/reverse`.
- `Idempotency-Key` header atau field `idempotency_key` mencegah transaksi ganda.

## 7. Aktivitas habit

- Satu log per kombinasi kegiatan + tanggal (unique constraint dan validasi).
- Tanggal yang lewat tidak otomatis menjadi `failed`; status awal `not_evaluated`.
- Evaluasi tanggal baru tidak menyentuh log tanggal lain.

## 8. Autentikasi sosial

- Aplikasi mobile mengirim `id_token` provider, bukan profil.
- Google diverifikasi lewat endpoint `tokeninfo` Google.
- Apple diverifikasi lewat JWKS resmi Apple (signature, issuer, audience, expiry).
- Access token provider tidak disimpan.

## 9. Cakupan fase

Phase 0–6 sudah diimplementasikan:

- Phase 0–1: fondasi, autentikasi, profil, task, activity.
- Phase 2: unified calendar (`/calendar/events`, `/calendar/summary`) dengan tampilan `month`/`week`/`agenda`, filter jenis, dan agregasi dari tabel sumber.
- Phase 3: workout (`/exercises`, `/workout-plans`, `/workout-sessions`).
- Phase 4: dompet, kategori, transaksi, `POST /transactions/{id}/reverse`, buku mutasi (`/wallets/{id}/mutations`), dan rekonsiliasi (`/wallets/{id}/reconcile`).
- Phase 5: quick capture (`/quick/todo`, `/quick/finance`) dan hybrid import (`/transaction-imports` + confirm/reject).
- Phase 6 (backend): notifikasi in-app (`/notifications`, preferensi di `/settings`) dan analytics (`/analytics`).

## 10. Ledger dan rekonsiliasi

- Seluruh perubahan saldo hanya lewat `App\Services\Finance\LedgerService`.
- `reconcile` menghitung `beginning_balance + mutations_in - mutations_out` dengan bcmath dan melaporkan `difference` + `matches`.
- Reversal membuat transaksi kompensasi baru (`source = reversal`) dan menandai transaksi asal `reversed`; mutasi asal tetap ada.

## 11. Workout

- Sesi menyimpan **snapshot** `session_name` dan `movement_name`, sehingga mengubah program/master gerakan tidak mengubah histori.
- Sesi selesai tidak dihapus; `DELETE` menandainya `skipped`.
- Program/gerakan yang sudah dipakai dinonaktifkan, bukan dihapus.
- `scheduled_date` adalah `DATE` murni.

## 12. Hybrid import

- Import selalu masuk berstatus `pending`; transaksi sah hanya lahir lewat `POST /transaction-imports/{id}/confirm`.
- `idempotency_key` unik per pengguna; pengiriman ulang mengembalikan baris yang sama (200).
- Import `confirmed` tidak dapat diubah/ditolak/dihapus.
- Jenis transaksi dan dompet ditentukan pengguna saat konfirmasi; mata uang import harus cocok dengan dompet.

## 13. Notifikasi dan pengaturan

- Tabel `notifications` (UUID, `dedupe_key`) dan `user_settings` (satu baris per pengguna, dibuat saat pertama dibutuhkan).
- Notifikasi dihasilkan ulang saat daftar diminta (tanpa worker), dengan deduplikasi per `dedupe_key`.
- Jenis: `todo_reminder`, `workout_reminder`, `activity_reminder`, `daily_summary`, `import_pending`.
- Ringkasan harian mengikuti `daily_summary_time` di zona waktu pengguna.
- Push notification belum dikirim ke APNs/FCM; `push_enabled` hanya preferensi.

## 14. Quick Capture

- `/quick/todo` wajib judul saja; `/quick/finance` wajib jenis + nominal.
- Bila pengguna hanya punya satu dompet aktif, `wallet_id` boleh kosong.
- Idempotency didukung untuk quick finance agar Shortcut yang diulang tidak menggandakan transaksi.

## 15. Yang sengaja belum dikerjakan

- Offline cache/sync penuh dan HealthKit/widgets (brief menyebutnya di luar MVP inti).
- Pengiriman push notification nyata (butuh kredensial APNs/FCM).
- Klien Flutter dan halaman panduan Shortcut iOS (pekerjaan sisi aplikasi, bukan backend).
