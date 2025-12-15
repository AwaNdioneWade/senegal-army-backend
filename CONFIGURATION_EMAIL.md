# Configuration de l'envoi d'emails

## Problème actuel
Par défaut, Laravel utilise le driver `'log'` qui écrit les emails dans les logs au lieu de les envoyer réellement.

## Solutions disponibles

### Option 1 : SMTP (Recommandé pour le développement et la production)

#### Configuration avec Gmail

1. **Créer un mot de passe d'application Gmail** :
   - Aller sur https://myaccount.google.com/apppasswords
   - Créer un mot de passe d'application (16 caractères)
   - Copier ce mot de passe

2. **Configurer le fichier `.env`** :
```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=votre-email@gmail.com
MAIL_PASSWORD=votre-mot-de-passe-application
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=votre-email@gmail.com
MAIL_FROM_NAME="${APP_NAME}"
```

#### Configuration avec Outlook/Hotmail

```env
MAIL_MAILER=smtp
MAIL_HOST=smtp-mail.outlook.com
MAIL_PORT=587
MAIL_USERNAME=votre-email@outlook.com
MAIL_PASSWORD=votre-mot-de-passe
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=votre-email@outlook.com
MAIL_FROM_NAME="${APP_NAME}"
```

#### Configuration avec un serveur SMTP personnalisé

```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.votre-serveur.com
MAIL_PORT=587
MAIL_USERNAME=votre-utilisateur
MAIL_PASSWORD=votre-mot-de-passe
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=noreply@votre-domaine.com
MAIL_FROM_NAME="${APP_NAME}"
```

### Option 2 : Mailgun (Recommandé pour la production)

1. **Créer un compte sur https://www.mailgun.com**
2. **Installer le package** :
```bash
composer require symfony/mailgun-mailer symfony/http-client
```

3. **Configurer le fichier `.env`** :
```env
MAIL_MAILER=mailgun
MAILGUN_DOMAIN=votre-domaine.mailgun.org
MAILGUN_SECRET=votre-cle-secrete
MAILGUN_ENDPOINT=api.mailgun.net
MAIL_FROM_ADDRESS=noreply@votre-domaine.com
MAIL_FROM_NAME="${APP_NAME}"
```

### Option 3 : SendGrid (Recommandé pour la production)

1. **Créer un compte sur https://sendgrid.com**
2. **Installer le package** :
```bash
composer require symfony/sendgrid-mailer symfony/http-client
```

3. **Configurer le fichier `.env`** :
```env
MAIL_MAILER=sendgrid
SENDGRID_API_KEY=votre-cle-api
MAIL_FROM_ADDRESS=noreply@votre-domaine.com
MAIL_FROM_NAME="${APP_NAME}"
```

### Option 4 : Postmark (Recommandé pour la production)

1. **Créer un compte sur https://postmarkapp.com**
2. **Configurer le fichier `.env`** :
```env
MAIL_MAILER=postmark
POSTMARK_TOKEN=votre-token
MAIL_FROM_ADDRESS=noreply@votre-domaine.com
MAIL_FROM_NAME="${APP_NAME}"
```

### Option 5 : AWS SES (Recommandé pour la production à grande échelle)

1. **Configurer AWS SES**
2. **Installer le package** :
```bash
composer require aws/aws-sdk-php
```

3. **Configurer le fichier `.env`** :
```env
MAIL_MAILER=ses
AWS_ACCESS_KEY_ID=votre-access-key
AWS_SECRET_ACCESS_KEY=votre-secret-key
AWS_DEFAULT_REGION=us-east-1
MAIL_FROM_ADDRESS=noreply@votre-domaine.com
MAIL_FROM_NAME="${APP_NAME}"
```

## Configuration rapide pour le développement (Gmail)

### Étapes :

1. **Modifier le fichier `.env`** dans `laragon/www/senegal-army-backend/.env` :

```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=votre-email@gmail.com
MAIL_PASSWORD=votre-mot-de-passe-application-gmail
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=votre-email@gmail.com
MAIL_FROM_NAME="Système de gestion militaire"
```

2. **Créer un mot de passe d'application Gmail** :
   - Aller sur https://myaccount.google.com/apppasswords
   - Sélectionner "Autre (nom personnalisé)" et entrer "Laravel App"
   - Cliquer sur "Générer"
   - Copier le mot de passe de 16 caractères
   - Utiliser ce mot de passe dans `MAIL_PASSWORD`

3. **Vider le cache de configuration** :
```bash
php artisan config:clear
```

4. **Tester l'envoi d'email** :
```bash
php artisan tinker
```
Puis dans tinker :
```php
Mail::raw('Test email', function ($message) {
    $message->to('test@example.com')->subject('Test');
});
```

## Vérification

Pour vérifier que la configuration fonctionne, vous pouvez :

1. **Vérifier les logs** :
```bash
tail -f storage/logs/laravel.log
```

2. **Tester avec un email de test** :
   - Créer un militaire dans l'application
   - Vérifier que l'email est bien reçu

## Notes importantes

- **Gmail** : Limite de 500 emails/jour pour les comptes gratuits
- **Mailgun** : 100 emails/jour gratuits, puis payant
- **SendGrid** : 100 emails/jour gratuits, puis payant
- **Postmark** : 100 emails/mois gratuits, puis payant
- **AWS SES** : Payant mais très économique (0.10$ pour 1000 emails)

## Pour le développement local

Si vous voulez juste tester sans configurer un vrai service SMTP, vous pouvez utiliser **Mailtrap** :

1. Créer un compte sur https://mailtrap.io
2. Configurer dans `.env` :
```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.mailtrap.io
MAIL_PORT=2525
MAIL_USERNAME=votre-username-mailtrap
MAIL_PASSWORD=votre-password-mailtrap
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=noreply@test.com
MAIL_FROM_NAME="Système de gestion militaire"
```

Les emails seront capturés dans Mailtrap et vous pourrez les voir sans les envoyer réellement.

