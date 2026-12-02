<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kesalahan Server - KampusLMS</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            margin: 0;
            padding: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f1f5f9;
            color: #1e293b;
            font-family: Arial, sans-serif;
        }

        .card {
            width: 100%;
            max-width: 440px;
            padding: 40px 32px;
            border-radius: 16px;
            background: white;
            text-align: center;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.08);
        }

        .code {
            margin: 0 0 16px;
            font-size: 64px;
            font-weight: 700;
        }

        h1 {
            margin: 0 0 12px;
            font-size: 24px;
        }

        p {
            margin: 0 0 24px;
            color: #64748b;
            line-height: 1.6;
        }

        a {
            display: inline-block;
            padding: 11px 20px;
            border-radius: 8px;
            background: #0f172a;
            color: white;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
        }

        a:hover {
            background: #334155;
        }
    </style>
</head>
<body>
    <main class="card">
        <p class="code">500</p>

        <h1>Terjadi Kesalahan Server</h1>

        <p>
            Maaf, terjadi kesalahan pada server saat memproses permintaan Anda.
            Silakan coba kembali. Hubungi administrator jika masalah berlanjut.
        </p>

        <a href="{{ route('dashboard') }}">Kembali ke Beranda</a>
    </main>
</body>
</html>