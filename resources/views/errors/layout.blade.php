<!DOCTYPE html>
<html lang="ka">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>@yield('title') | SENTRA</title>
        <style>
            body { margin: 0; min-height: 100vh; display: grid; place-items: center; font-family: system-ui, sans-serif; background: #f6f8fb; color: #0f1f3d; text-align: center; }
            main { max-width: 32rem; padding: 2rem; }
            .code { font-size: 4.5rem; font-weight: 900; opacity: .12; margin: 0; }
            h1 { font-size: 1.5rem; margin: .5rem 0; }
            p { color: #5b6475; line-height: 1.6; }
            a { display: inline-block; margin-top: 1rem; padding: .75rem 1.25rem; border-radius: .5rem; background: #0f1f3d; color: #fff; text-decoration: none; font-weight: 600; }
        </style>
    </head>
    <body>
        <main>
            <p class="code">@yield('code')</p>
            <h1>@yield('title')</h1>
            <p>@yield('message')</p>
            <a href="/">მთავარ გვერდზე დაბრუნება</a>
        </main>
    </body>
</html>
