# EduSmart REST API Contract — CP-03 (Backend Foundation & Authentication)

**Base URL (Development):** `http://127.0.0.1:8000/api/v1`  
**Format:** JSON (`Content-Type: application/json`, `Accept: application/json`)  
**Standar Response Sukses:**
```json
{
  "success": true,
  "message": "...",
  "data": {},
  "meta": null
}
```
**Standar Response Gagal:**
```json
{
  "success": false,
  "message": "...",
  "errors": {
    "field": "Penjelasan kesalahan."
  }
}
```

---

## 1. Health Endpoint

| Method | Path | Auth | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/health` | Public | Status layanan PHP REST API, ekstensi wajib, dan status konfigurasi database. |

---

## 2. Authentication & Profile (`/api/v1/auth/*`)

| Method | Path | Auth & Role | Rate Limit | Deskripsi |
| :--- | :--- | :--- | :--- | :--- |
| `POST` | `/api/v1/auth/login` | Public | Ya | Verifikasi email & password; mengembalikan `access_token` (TTL 900s), `refresh_token` (TTL 7 hari), dan flag `must_change_password`. |
| `POST` | `/api/v1/auth/register` | Public | Ya | Registrasi Guru/Siswa dengan `full_name`, `identity_number`, `invitation_code`, `email`, `password`. **Dilarang mengirim `role`**; role ditetapkan otomatis dari tabel `preregistrations`. |
| `POST` | `/api/v1/auth/refresh` | Public (Refresh Token) | Ya | Rotasi refresh token: mencabut sesi lama dan menerbitkan pasangan token baru. Deteksi penggunaan ulang token lama mencabut seluruh sesi aktif pengguna. |
| `POST` | `/api/v1/auth/recovery/reset` | Public (Recovery Token) | Ya | Menyelesaikan *Access Recovery* dengan `email`, `recovery_token`, dan `new_password`; mencabut seluruh sesi aktif pengguna. |
| `POST` | `/api/v1/auth/logout` | Bearer Token | Tidak | Mencabut sesi autentikasi saat ini. |
| `GET` | `/api/v1/auth/me` | Bearer Token | Tidak | Mengambil profil pengguna aktif yang sedang login. |
| `PATCH` | `/api/v1/auth/me` | Bearer Token | Tidak | Memperbarui profil yang diizinkan (`full_name`, `phone`). Tidak boleh mengubah `role` atau `status`. |
| `POST` | `/api/v1/auth/change-password` | Bearer Token | Tidak | Mengganti password (`current_password`, `new_password`) dan menonaktifkan flag `must_change_password`. |

*(Catatan Keamanan: Jika `users.must_change_password = true`, `AuthMiddleware` menolak akses ke endpoint lain dengan HTTP `403` kecuali `/auth/me`, `/auth/logout`, `/auth/change-password`, dan `/auth/refresh`.)*

---

## 3. User Management & Preregistration (`/api/v1/users/*`) — Admin Only

Seluruh endpoint di bawah ini mensyaratkan `Authorization: Bearer <token>` dengan `role = admin`.

| Method | Path | Deskripsi |
| :--- | :--- | :--- |
| `GET` | `/api/v1/users` | Daftar pengguna terpaginasi (`page`, `limit` max 100, filter `role`, `status`, `search`). |
| `POST` | `/api/v1/users` | Pembuatan akun manual oleh Admin (`FR-ADM-005`). Menetapkan `must_change_password = true`; jika `password` tidak dikirim, backend menghasilkan `temporary_password` acak sekali tampil. |
| `GET` | `/api/v1/users/{id}` | Detail pengguna berdasarkan UUID. |
| `PATCH` | `/api/v1/users/{id}` | Memperbarui data pengguna (`full_name`, `phone`, `student_number`, `employee_number`). Perubahan `role` ditolak (`422`). |
| `PATCH` | `/api/v1/users/{id}/status` | Mengubah status akun (`active`, `inactive`, `suspended`). Menonaktifkan/menangguhkan akun otomatis mencabut seluruh sesi aktif pengguna. |
| `POST` | `/api/v1/users/preregistrations` | Membuat data pra-registrasi (`full_name`, `identity_number`, `role` [`teacher`\|`student`], opsional `email`, `expires_at`) dan mengembalikan `invitation_code` sekali pakai. |
| `GET` | `/api/v1/users/preregistrations` | Daftar pra-registrasi terpaginasi (filter `status`, `role`). |
| `POST` | `/api/v1/users/preregistrations/{id}/revoke` | Mencabut kode pra-registrasi yang masih berstatus `pending`. |
| `POST` | `/api/v1/users/{id}/recovery` | Menerbitkan `recovery_token` sekali pakai (berlaku 1 jam) untuk *Access Recovery* (`FR-ADM-010`) dan mencatat ke `audit_logs` tanpa menyimpan token asli. |

---

## 4. Audit Logs (`/api/v1/audit-logs`) — Admin Only

| Method | Path | Deskripsi |
| :--- | :--- | :--- |
| `GET` | `/api/v1/audit-logs` | Daftar jejak audit terpaginasi (filter `user_id`, `action`, `entity_type`). Field sensitif otomatis disanitasi (`[REDACTED]`). |
