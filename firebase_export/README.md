# Impor Data KostKu ke Firebase Firestore

Folder ini berisi hasil ekspor tabel MariaDB `kostku_pweb` dalam format JSON (tanpa hash password `user`) serta script untuk mengimpornya ke **Firebase Firestore**.

## Langkah Impor

1. Buka **Firebase Console** $\rightarrow$ pilih project Anda $\rightarrow$ aktifkan **Cloud Firestore** (Database).
2. Buka **Project Settings** $\rightarrow$ tab **Service Accounts** $\rightarrow$ klik **Generate new private key**.
3. Simpan file JSON tersebut sebagai `firebase_export/serviceAccountKey.json` (file ini sudah di-ignore oleh `.gitignore` agar tidak ter-push ke GitHub).
4. Jalankan perintah berikut dari folder `firebase_export/`:
   ```bash
   npm install
   npm run import
   ```
5. Seluruh koleksi (`user`, `kost`, `kamar`, `kamar_properti`, `pemesanan`, `penghuni`, `tagihan`) akan masuk ke Firestore dengan ID dokumen yang sama seperti di database SQL.
