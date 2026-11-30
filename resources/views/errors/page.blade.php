<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="robots" content="noindex, nofollow" />
    <meta name="theme-color" content="#f5f8f2" />
    <title>{{ $status }} | MediSphere</title>
    <style>
      * { box-sizing: border-box; }
      body { min-height: 100vh; display: grid; place-items: center; margin: 0; padding: 1.5rem; background: #f5f8f2; color: #173f34; font-family: system-ui, sans-serif; }
      main { width: min(100%, 560px); padding: clamp(2rem, 7vw, 4rem); border: 1px solid #dce8da; border-radius: 12px; background: #fff; box-shadow: 0 20px 50px #365b3d12; text-align: center; }
      .brand { display: inline-flex; align-items: center; gap: .65rem; margin-bottom: 2.5rem; color: #173f34; font-size: 1.35rem; font-weight: 750; letter-spacing: -.08em; line-height: .8; text-decoration: none; }
      .brand img { width: 40px; height: 40px; object-fit: contain; }
      .brand-accent { color: #679b75; }
      .brand small { display: block; margin-top: .42rem; color: #526a5d; font-size: .48rem; font-weight: 750; letter-spacing: .25em; }
      .code { display: block; margin-bottom: .7rem; color: #528b64; font-size: .75rem; font-weight: 800; letter-spacing: .16em; }
      h1 { margin: 0; font-size: clamp(1.7rem, 5vw, 2.3rem); letter-spacing: -.04em; }
      p { margin: 1rem auto 1.8rem; color: #526a5d; font-size: .95rem; line-height: 1.75; }
      .button { display: inline-flex; justify-content: center; align-items: center; gap: .8rem; min-height: 48px; padding: .8rem 1.2rem; border-radius: 6px; background: #205a43; color: #fff; font-size: .85rem; font-weight: 700; text-decoration: none; }
      .button:hover { background: #174b37; }
    </style>
  </head>
  <body>
    <main>
      <a class="brand" href="{{ url('/') }}" aria-label="MediSphere home">
        <img src="{{ asset('medisphere-logo.png') }}" alt="" />
        <span>Medi<span class="brand-accent">Sphere</span><small>PLATFORM</small></span>
      </a>
      <span class="code">{{ $status }}</span>
      <h1>{{ $title }}</h1>
      <p>{{ $message }}</p>
      <a class="button" href="{{ url('/') }}">Return to MediSphere <span aria-hidden="true">→</span></a>
    </main>
  </body>
</html>
