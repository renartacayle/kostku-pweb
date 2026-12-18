<?php
declare(strict_types=1);

/**
 * Upload an image file into the img/ directory with extension, MIME, and size checks.
 *
 * @param array $file Entry from $_FILES.
 * @return array{status: bool, message: string}
 */
function upload_foto(array $file): array
{
    $hasil = [
        'status' => true,
        'message' => '',
    ];

    $nama_file = (string) ($file['name'] ?? '');
    $ukuran_file = (int) ($file['size'] ?? 0);
    $tmp_file = (string) ($file['tmp_name'] ?? '');
    $error_file = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($error_file !== UPLOAD_ERR_OK || $tmp_file === '' || !is_uploaded_file($tmp_file)) {
        $hasil['status'] = false;
        $hasil['message'] = 'Gagal mengunggah file.';
        return $hasil;
    }

    $ekstensi_valid = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    $ekstensi = strtolower(pathinfo($nama_file, PATHINFO_EXTENSION));

    if (!in_array($ekstensi, $ekstensi_valid, true)) {
        $hasil['status'] = false;
        $hasil['message'] = 'Format file harus jpg, jpeg, png, gif, atau webp.';
        return $hasil;
    }

    if ($ukuran_file > 2 * 1024 * 1024) {
        $hasil['status'] = false;
        $hasil['message'] = 'Ukuran file maksimal 2 MB.';
        return $hasil;
    }

    if (@getimagesize($tmp_file) === false) {
        $hasil['status'] = false;
        $hasil['message'] = 'File yang diunggah bukan gambar yang valid.';
        return $hasil;
    }

    $target_dir = __DIR__ . '/img';
    if (!is_dir($target_dir)) {
        mkdir($target_dir, 0755, true);
    }

    $nama_baru = date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ekstensi;
    $tujuan = $target_dir . '/' . $nama_baru;

    if (!move_uploaded_file($tmp_file, $tujuan)) {
        $hasil['status'] = false;
        $hasil['message'] = 'Tidak dapat menyimpan file ke folder img/.';
        return $hasil;
    }

    $hasil['message'] = $nama_baru;
    return $hasil;
}

/**
 * Upload a video file into the video/ directory with extension, MIME, and size checks.
 *
 * @param array $file Entry from $_FILES.
 * @return array{status: bool, message: string}
 */
function upload_video(array $file): array
{
    $hasil = [
        'status' => true,
        'message' => '',
    ];

    $nama_file = (string) ($file['name'] ?? '');
    $ukuran_file = (int) ($file['size'] ?? 0);
    $tmp_file = (string) ($file['tmp_name'] ?? '');
    $error_file = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($error_file !== UPLOAD_ERR_OK || $tmp_file === '' || !is_uploaded_file($tmp_file)) {
        $hasil['status'] = false;
        $hasil['message'] = 'Gagal mengunggah video (pastikan ukuran tidak melebihi batas server).';
        return $hasil;
    }

    $ekstensi_valid = ['mp4', 'webm', 'mov'];
    $ekstensi = strtolower(pathinfo($nama_file, PATHINFO_EXTENSION));
    if (!in_array($ekstensi, $ekstensi_valid, true)) {
        $hasil['status'] = false;
        $hasil['message'] = 'Format video harus mp4, webm, atau mov.';
        return $hasil;
    }

    if ($ukuran_file > 25 * 1024 * 1024) {
        $hasil['status'] = false;
        $hasil['message'] = 'Ukuran video maksimal 25 MB.';
        return $hasil;
    }

    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmp_file);
        if (!str_starts_with($mime, 'video/')) {
            $hasil['status'] = false;
            $hasil['message'] = 'File yang diunggah bukan video yang valid.';
            return $hasil;
        }
    }

    $target_dir = __DIR__ . '/video';
    if (!is_dir($target_dir)) {
        mkdir($target_dir, 0755, true);
    }

    $nama_baru = date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ekstensi;
    $tujuan = $target_dir . '/' . $nama_baru;

    if (!move_uploaded_file($tmp_file, $tujuan)) {
        $hasil['status'] = false;
        $hasil['message'] = 'Tidak dapat menyimpan video ke folder video/.';
        return $hasil;
    }

    $hasil['message'] = $nama_baru;
    return $hasil;
}
