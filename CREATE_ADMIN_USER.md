# Création de l'utilisateur administrateur

## Instructions

Pour créer l'utilisateur administrateur dans la base de données, exécutez les commandes suivantes :

### 1. Exécuter la migration pour ajouter le champ matricule
```bash
php artisan migrate
```

### 2. Exécuter le seeder pour créer l'utilisateur admin
```bash
php artisan db:seed --class=AdminUserSeeder
```

Ou pour exécuter tous les seeders :
```bash
php artisan db:seed
```

## Informations de connexion

Une fois le seeder exécuté, l'utilisateur admin sera créé avec les informations suivantes :

- **Matricule** : ADM000
- **Email** : adm000@armee.sn
- **Password** : Azerty2025@
- **Role** : admin

## Notes

- Si un utilisateur admin existe déjà, il sera supprimé et recréé
- Le matricule ADM000 est unique et ne peut être utilisé que par cet administrateur
- C'est l'unique admin du projet

