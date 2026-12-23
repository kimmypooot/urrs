<!DOCTYPE html>
<html lang="en">
{{-- Shown while the database is being replaced, so it reads nothing from it and needs no built files. --}}
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>URRS is closed for a moment</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font-family: system-ui, sans-serif; background: #f4f5fa; color: #1f2937; }
        main { max-width: 32rem; margin: 1rem; padding: 2rem; background: #fff; border: 1px solid #d9dce6; border-radius: .5rem; }
        h1 { margin: 0 0 .75rem; font-size: 1.25rem; color: #2a3190; }
        p { margin: 0; line-height: 1.6; }
    </style>
</head>
<body>
    <main>
        <h1>URRS is closed for a moment</h1>
        <p>{{ $message }}</p>
    </main>
</body>
</html>
