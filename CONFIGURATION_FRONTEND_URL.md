# Configuration de l'URL Frontend pour les emails

## Problème
Les liens de réinitialisation de mot de passe dans les emails pointent vers `localhost:3000` alors que votre serveur Angular tourne sur `localhost:4200`.

## Solution

### 1. Modifier le fichier `.env`

Ouvrez le fichier `.env` dans `laragon/www/senegal-army-backend/` et ajoutez ou modifiez la ligne suivante :

```env
FRONTEND_URL=http://localhost:4200
```

### 2. Vider le cache de configuration

Après avoir modifié le `.env`, exécutez ces commandes dans le terminal :

```bash
cd laragon/www/senegal-army-backend
php artisan config:clear
php artisan cache:clear
```

### 3. Vérifier la configuration

Pour vérifier que la configuration est correcte, vous pouvez exécuter :

```bash
php artisan tinker
```

Puis dans tinker :

```php
config('app.frontend_url')
```

Cela devrait afficher : `"http://localhost:4200"`

### 4. Tester

Après ces modifications, demandez un nouveau lien de réinitialisation de mot de passe. Le lien dans l'email devrait maintenant pointer vers `http://localhost:4200/password-reset/...`

## Note importante

- Assurez-vous que le serveur Angular est bien démarré sur le port 4200
- Si vous changez le port du serveur Angular, n'oubliez pas de mettre à jour `FRONTEND_URL` dans le `.env`
- Après chaque modification du `.env`, exécutez `php artisan config:clear`

