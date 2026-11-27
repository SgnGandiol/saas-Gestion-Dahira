<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Réinitialisation de mot de passe</title>
  <style>
    body { margin: 0; padding: 0; background: #f3f4f6; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; }
    .wrapper { max-width: 560px; margin: 40px auto; background: #fff; border-radius: 16px; overflow: hidden; box-shadow: 0 1px 4px rgba(0,0,0,.08); }
    .header { background: #059669; padding: 32px 40px; text-align: center; }
    .header h1 { margin: 0; color: #fff; font-size: 20px; font-weight: 700; letter-spacing: -0.3px; }
    .header p { margin: 4px 0 0; color: rgba(255,255,255,.8); font-size: 13px; }
    .body { padding: 36px 40px; }
    .body p { color: #374151; font-size: 15px; line-height: 1.6; margin: 0 0 16px; }
    .btn-wrap { text-align: center; margin: 28px 0; }
    .btn { display: inline-block; background: #059669; color: #fff; text-decoration: none; padding: 14px 32px; border-radius: 10px; font-size: 15px; font-weight: 600; }
    .expire { background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 10px; padding: 12px 16px; font-size: 13px; color: #6b7280; text-align: center; margin-top: 8px; }
    .url-fallback { font-size: 12px; color: #9ca3af; word-break: break-all; margin-top: 20px; }
    .footer { border-top: 1px solid #f3f4f6; padding: 20px 40px; text-align: center; font-size: 12px; color: #9ca3af; }
  </style>
</head>
<body>
  <div class="wrapper">
    <div class="header">
      <h1>SGD — Gestion Dahira</h1>
      <p>Réinitialisation de mot de passe</p>
    </div>
    <div class="body">
      <p>Bonjour <strong>{{ $userName }}</strong>,</p>
      <p>Vous avez demandé à réinitialiser votre mot de passe. Cliquez sur le bouton ci-dessous pour choisir un nouveau mot de passe :</p>
      <div class="btn-wrap">
        <a href="{{ $resetUrl }}" class="btn">Réinitialiser mon mot de passe</a>
      </div>
      <div class="expire">Ce lien expire dans <strong>1 heure</strong>. Si vous n'avez pas fait cette demande, ignorez cet email.</div>
      <p class="url-fallback">Si le bouton ne fonctionne pas, copiez ce lien dans votre navigateur :<br>{{ $resetUrl }}</p>
    </div>
    <div class="footer">
      © {{ date('Y') }} SGD — Système de Gestion Dahira · Ce message est généré automatiquement.
    </div>
  </div>
</body>
</html>
