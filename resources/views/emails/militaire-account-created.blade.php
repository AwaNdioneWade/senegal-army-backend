<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Création de votre compte militaire</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            line-height: 1.6;
            color: #333;
            max-width: 600px;
            margin: 0 auto;
            padding: 20px;
        }
        .header {
            background-color: #1a365d;
            color: white;
            padding: 20px;
            text-align: center;
            border-radius: 5px 5px 0 0;
        }
        .content {
            background-color: #f9f9f9;
            padding: 30px;
            border: 1px solid #ddd;
            border-top: none;
        }
        .credentials {
            background-color: #fff;
            border: 2px solid #1a365d;
            border-radius: 5px;
            padding: 20px;
            margin: 20px 0;
        }
        .credential-item {
            margin: 10px 0;
            padding: 10px;
            background-color: #f0f0f0;
            border-left: 4px solid #1a365d;
        }
        .label {
            font-weight: bold;
            color: #1a365d;
        }
        .value {
            font-family: monospace;
            font-size: 16px;
            color: #333;
            margin-top: 5px;
        }
        .warning {
            background-color: #fff3cd;
            border: 1px solid #ffc107;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
            color: #856404;
        }
        .footer {
            text-align: center;
            margin-top: 20px;
            padding: 20px;
            color: #666;
            font-size: 12px;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>Création de votre compte militaire</h1>
    </div>
    
    <div class="content">
        <p>Bonjour <strong>{{ $nom }} {{ $prenom }}</strong>,</p>
        
        <p>Votre compte militaire a été créé avec succès. Voici vos identifiants de connexion :</p>
        
        <div class="credentials">
            <div class="credential-item">
                <div class="label">Matricule :</div>
                <div class="value">{{ $matricule }}</div>
            </div>
            
            <div class="credential-item">
                <div class="label">Email :</div>
                <div class="value">{{ $email }}</div>
            </div>
            
            <div class="credential-item">
                <div class="label">Mot de passe temporaire :</div>
                <div class="value">{{ $password }}</div>
            </div>
        </div>
        
        <div class="warning">
            <strong>⚠️ Important :</strong> Pour des raisons de sécurité, veuillez changer ce mot de passe temporaire lors de votre première connexion.
        </div>
        
        <p>Vous pouvez maintenant vous connecter à votre compte en utilisant votre <strong>matricule</strong> et le <strong>mot de passe</strong> fourni ci-dessus.</p>
        
        <p>Si vous avez des questions ou rencontrez des problèmes, veuillez contacter l'administration.</p>
    </div>
    
    <div class="footer">
        <p>Ce message a été envoyé automatiquement, merci de ne pas y répondre.</p>
        <p>&copy; {{ date('Y') }} - Système de gestion militaire</p>
    </div>
</body>
</html>

