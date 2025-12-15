# Configuration Email Gmail pour l'envoi d'emails

## Problème
Par défaut, Laravel utilise le driver `log` qui ne fait qu'enregistrer les emails dans les logs au lieu de les envoyer réellement.

## Solution : Configuration Gmail SMTP

### 1. Modifier le fichier `.env`

Ajoutez ou modifiez les lignes suivantes dans votre fichier `.env` :

```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=votre-email@gmail.com
MAIL_PASSWORD=votre-mot-de-passe-application
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=votre-email@gmail.com
MAIL_FROM_NAME="${APP_NAME}"

# Optionnel : MAIL_SCHEME n'est pas nécessaire pour Gmail SMTP
# Vous pouvez le laisser à null ou le supprimer
# MAIL_SCHEME=null
```

### 2. Créer un mot de passe d'application Gmail

Gmail nécessite un **mot de passe d'application** (App Password) au lieu de votre mot de passe normal si vous avez activé l'authentification à deux facteurs (2FA).

#### Étapes pour créer un mot de passe d'application :

1. Allez sur https://myaccount.google.com/
2. Cliquez sur **Sécurité** dans le menu de gauche
3. Sous **Connexion à Google**, cliquez sur **Validation en deux étapes** (activez-la si ce n'est pas déjà fait)
4. En bas de la page, cliquez sur **Mots de passe des applications**
5. Sélectionnez **Autre (nom personnalisé)** et donnez un nom (ex: "Laravel App")
6. Cliquez sur **Générer**
7. **Copiez le mot de passe de 16 caractères** (vous ne pourrez plus le voir après)
8. Utilisez ce mot de passe dans `MAIL_PASSWORD` dans votre `.env`

### 3. Si vous n'avez pas activé la 2FA

Si vous n'avez pas activé l'authentification à deux facteurs, vous devez :
1. Activer la 2FA (recommandé pour la sécurité)
2. OU utiliser un mot de passe d'application (nécessite 2FA)
3. OU activer "Autoriser les applications moins sécurisées" (non recommandé, et Google peut bloquer cela)

### 4. Vérifier la configuration

Après avoir modifié le `.env`, exécutez :

```bash
php artisan config:clear
php artisan cache:clear
```

### 5. Tester l'envoi d'email

Vous pouvez tester l'envoi d'email en créant un nouveau militaire. Les logs dans `storage/logs/laravel.log` vous indiqueront si l'email a été envoyé avec succès ou s'il y a eu une erreur.

### 6. Vérifier les logs

Si l'email ne passe toujours pas, vérifiez les logs :

```bash
tail -f storage/logs/laravel.log
```

Recherchez les erreurs contenant "mail" ou "smtp".

## Configuration alternative : Mailtrap (pour le développement)

Pour tester sans envoyer de vrais emails, vous pouvez utiliser Mailtrap :

```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.mailtrap.io
MAIL_PORT=2525
MAIL_USERNAME=votre-username-mailtrap
MAIL_PASSWORD=votre-password-mailtrap
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=test@example.com
MAIL_FROM_NAME="Test App"
```

## Erreurs courantes

### Erreur : "Connection could not be established"
- Vérifiez que `MAIL_HOST` est correct (`smtp.gmail.com`)
- Vérifiez que `MAIL_PORT` est `587` (TLS) ou `465` (SSL)
- Vérifiez votre connexion internet

### Erreur : "Authentication failed"
- Vérifiez que vous utilisez un **mot de passe d'application** et non votre mot de passe Gmail normal
- Vérifiez que la 2FA est activée sur votre compte Gmail

### Erreur : "Connection timeout"
- Vérifiez que le port `587` n'est pas bloqué par votre pare-feu
- Essayez le port `465` avec `MAIL_ENCRYPTION=ssl`

## Note importante

Le mot de passe d'application est différent de votre mot de passe Gmail normal. Il est spécifiquement généré pour les applications tierces et est plus sécurisé.

