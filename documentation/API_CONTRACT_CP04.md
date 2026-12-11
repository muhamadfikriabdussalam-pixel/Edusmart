# EduSmart REST API Contract — CP-04 (Classes & Admin Monitoring)

Melanjutkan [API_CONTRACT_CP03.md](file:///c:/Users/User/Downloads/Edusmart/documentation/API_CONTRACT_CP03.md).

---

## 1. Class Management (`/api/v1/classes/*`)

| Method | Path | Auth & Hak Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/classes` | Bearer Token (`admin`: semua; `teacher`: kelas yg ditugaskan/wali kelas; `student`: kelas terdaftar) | Daftar kelas terpaginasi (filter `status`, `academic_year`, `search`). |
| `POST` | `/api/v1/classes` | Admin only | Membuat kelas baru (`class_name`, `academic_year`, opsional `grade_level`, `homeroom_teacher_id`, `description`, `status`). |
| `GET` | `/api/v1/classes/{id}` | Bearer Token (Admin atau anggota/wali kelas terkait) | Detail kelas. Akses lintas kelas ditolak (`403`). |
| `PATCH` | `/api/v1/classes/{id}` | Admin only | Memperbarui informasi kelas. |
| `DELETE` | `/api/v1/classes/{id}` | Admin only | Menonaktifkan kelas (`status = 'inactive'`) tanpa menghapus riwayat akademik. |
| `GET` | `/api/v1/classes/{id}/members` | Bearer Token (Admin atau anggota/wali kelas terkait) | Daftar anggota kelas (`?status=active\|inactive\|all`). |
| `POST` | `/api/v1/classes/{id}/members` | Admin only | Menambahkan/mengaktifkan kembali anggota (`user_id`, `membership_role` [`teacher`\|`student`]). Memvalidasi role & status aktif user. |
| `DELETE` | `/api/v1/classes/{id}/members/{user_id}` | Admin only | Menonaktifkan keanggotaan (`status = 'inactive'`). |

---

## 2. Admin Monitoring & Reports (`/api/v1/admin/*`) — Admin Only

| Method | Path | Deskripsi |
| :--- | :--- | :--- |
| `GET` | `/api/v1/admin/overview` | Ringkasan jumlah pengguna, guru, siswa, kelas aktif, pra-registrasi pending, presensi (5 status), tugas, aktivitas AI, dan 10 log aktivitas terbaru. |
| `GET` | `/api/v1/admin/attendance` | Monitoring sesi presensi terpaginasi (filter `class_id`, `date`, `status`) beserta agregat `present`, `late`, `absent`, `excused`, `sick`. |
| `GET` | `/api/v1/admin/assignments` | Monitoring tugas terpaginasi (filter `class_id`, `teacher_id`, `status`) beserta jumlah pengumpulan, penilaian, dan keterlambatan. |
| `GET` | `/api/v1/admin/ai-monitoring` | Ringkasan agregat EcoLens AI, Knowledge Assistant (tanpa membuka isi chat pribadi), AI Feedback, dan Model Registry. |
| `GET` | `/api/v1/admin/reports` | Rekapitulasi per kelas berdasarkan filter `class_id`, `date_from`, `date_to`. |
