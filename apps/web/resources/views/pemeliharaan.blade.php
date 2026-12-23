<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <meta name="color-scheme" content="dark" />
  <meta name="robots" content="noindex" />
  <title>Sedang dalam pemeliharaan - {{ config('identitas.nama') }}</title>
  <link rel="icon" type="image/png" sizes="32x32" href="/brand/favicon-32x32.png" />
  <link rel="stylesheet" href="@aset('/css/fonts.css')" />
  <link rel="stylesheet" href="@aset('/css/globals.css')" />
</head>
<body>
  <main style="min-height: 100vh; display: grid; place-content: center; text-align: center; padding: 24px;">
    <h1>Sedang dalam pemeliharaan</h1>
    <p>{{ config('identitas.nama') }} sedang diperbarui. Silakan coba lagi nanti.</p>
  </main>
</body>
</html>
