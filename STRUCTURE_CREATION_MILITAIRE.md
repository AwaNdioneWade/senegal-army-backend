# Structure de données pour la création d'un militaire

## Endpoint
`POST /api/register/militaire`

## Format
`Content-Type: application/json`

## Structure complète

```json
{
  // ========== CHAMPS OBLIGATOIRES ==========
  "nom": "string (max 255 caractères) - REQUIRED",
  "prenom": "string (max 255 caractères) - REQUIRED",
  "grade": "string (max 255 caractères) - REQUIRED",
  "posteAffectation": "string (max 255 caractères) - REQUIRED",
  
  // ========== CHAMPS OPTIONNELS ==========
  "matricule": "string (max 255) - OPTIONAL (généré automatiquement si vide)",
  "email": "string (email valide, max 255) - OPTIONAL (généré si vide)",
  "telephone": "string (max 20 caractères) - OPTIONAL",
  "statutCompte": "string - OPTIONAL - Valeurs: 'actif' | 'inactif' (défaut: 'actif')",
  "statut": "string (max 255) - OPTIONAL - Statut opérationnel (ex: 'En poste', 'Absent', etc.)",
  "unite": "string (max 255) - OPTIONAL",
  "dateNaissance": "string (format date: YYYY-MM-DD) - OPTIONAL",
  "photo": "string - OPTIONAL - URL valide OU base64 (data:image/...;base64,...) - Max 5MB",
  "notes": "string - OPTIONAL",
  "chefPosteId": "integer - OPTIONAL - ID du chef de poste (user_id)",
  
  // ========== CHAMPS POUR CRÉATION CHEF DE POSTE ==========
  "estChefPoste": "boolean - OPTIONAL - true si ce militaire est aussi chef de poste",
  "posteChef": "string (max 255) - REQUIRED si estChefPoste === true - Nom du poste à diriger",
  "dateAffectationChef": "string (format date: YYYY-MM-DD) - OPTIONAL - Date d'affectation comme chef"
}
```

## Exemple complet

```json
{
  "nom": "Dupont",
  "prenom": "Jean",
  "grade": "Sergent",
  "posteAffectation": "Garde principale",
  "email": "jean.dupont@mailinator.com",
  "telephone": "771234567",
  "statutCompte": "actif",
  "statut": "En poste",
  "unite": "1ère Compagnie",
  "dateNaissance": "1990-05-15",
  "photo": null,
  "notes": "Militaire expérimenté",
  "chefPosteId": 101,
  "estChefPoste": true,
  "posteChef": "Poste de commandement",
  "dateAffectationChef": "2025-12-03"
}
```

## Exemple minimal (champs obligatoires uniquement)

```json
{
  "nom": "Dupont",
  "prenom": "Jean",
  "grade": "Sergent",
  "posteAffectation": "Garde principale"
}
```

## Règles importantes

### 1. Matricule
- Si non fourni ou vide, généré automatiquement à partir du prénom et nom
- Format généré : `PRENOM2LETTERS + NOM2LETTERS + 001` (ex: `JEDU001`)

### 2. Email
- Si non fourni, généré automatiquement : `matricule@armee.sn`
- Doit être unique dans la table `users`

### 3. Photo
- Format accepté : URL valide OU base64
- Base64 : `data:image/jpeg;base64,/9j/4AAQSkZJRg...`
- Taille max : 5MB (environ 6.7MB en base64)

### 4. Chef de poste
- Si `estChefPoste: true`, alors `posteChef` est **OBLIGATOIRE**
- Si `estChefPoste: true`, un enregistrement `ChefPoste` sera créé automatiquement
- `dateAffectationChef` : si non fourni, utilise la date du jour

### 5. Dates
- Format : `YYYY-MM-DD` (ex: `2025-12-03`)
- Exemples valides : `"2025-12-03"`, `"1990-05-15"`

### 6. Types de données
- `estChefPoste` : doit être un **booléen** (`true` ou `false`), pas une chaîne
- `chefPosteId` : doit être un **nombre entier** (integer)
- Tous les autres champs string peuvent être des chaînes vides `""` ou `null`

## Réponse attendue

### Succès (201 Created)
```json
{
  "message": "Compte militaire créé avec succès. Les identifiants ont été envoyés par email.",
  "success": true,
  "user": {
    "id": 62,
    "matricule": "MOSE001",
    "nom": "Dupont",
    "prenom": "Jean",
    "email": "mose001@armee.sn",
    "grade": "Sergent",
    "posteAffectation": "Garde principale",
    "telephone": "771234567",
    "statutCompte": "actif",
    "statut": "En poste",
    "unite": "1ère Compagnie",
    "dateNaissance": "1990-05-15",
    "photo": null,
    "notes": "Militaire expérimenté",
    "chefPosteId": 101
  },
  "posteChef": {
    "id": 62,
    "estChefPoste": true,
    "poste": "Poste de commandement",
    "posteId": 15,
    "dateAffectation": "2025-12-03"
  }
}
```

**Note :** Le champ `posteChef` sera `null` si :
- `estChefPoste` est `false` ou non fourni
- `posteChef` est vide ou non fourni
- Une erreur survient lors de la création du chef de poste

### Erreur de validation (422 Unprocessable Entity)
```json
{
  "message": "Les données fournies ne sont pas valides.",
  "errors": {
    "nom": ["Le champ nom est obligatoire."],
    "grade": ["Le champ grade est obligatoire."],
    "posteChef": ["Le poste à diriger est obligatoire si le militaire est chef de poste."]
  }
}
```

## Notes importantes

1. **estChefPoste** doit être envoyé comme un **booléen JavaScript** (`true`/`false`), pas comme une chaîne
2. Si `estChefPoste: true`, le champ `posteChef` devient **obligatoire**
3. Le `matricule` est généré automatiquement s'il n'est pas fourni
4. L'`email` est généré automatiquement s'il n'est pas fourni (format: `matricule@armee.sn`)
5. Le `chefPoste` dans la réponse sera `null` si `estChefPoste` est `false` ou si `posteChef` est vide

