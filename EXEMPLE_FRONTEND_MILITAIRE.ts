/**
 * Interface TypeScript pour la création d'un militaire
 * À utiliser dans le frontend Angular
 */

export interface CreateMilitairePayload {
  // ========== CHAMPS OBLIGATOIRES ==========
  nom: string;                    // REQUIRED - max 255 caractères
  prenom: string;                 // REQUIRED - max 255 caractères
  grade: string;                  // REQUIRED - max 255 caractères
  posteAffectation: string;      // REQUIRED - max 255 caractères
  
  // ========== CHAMPS OPTIONNELS ==========
  matricule?: string | null;      // OPTIONAL - généré automatiquement si vide
  email?: string | null;          // OPTIONAL - généré automatiquement si vide
  telephone?: string | null;      // OPTIONAL - max 20 caractères
  statutCompte?: 'actif' | 'inactif';  // OPTIONAL - défaut: 'actif'
  statut?: string | null;         // OPTIONAL - Statut opérationnel
  unite?: string | null;          // OPTIONAL - max 255 caractères
  dateNaissance?: string | null;  // OPTIONAL - format: 'YYYY-MM-DD'
  photo?: string | null;           // OPTIONAL - URL ou base64 (max 5MB)
  notes?: string | null;          // OPTIONAL
  chefPosteId?: number | null;    // OPTIONAL - ID du chef de poste (user_id)
  
  // ========== CHAMPS POUR CRÉATION CHEF DE POSTE ==========
  estChefPoste?: boolean;         // OPTIONAL - true si ce militaire est aussi chef de poste
  posteChef?: string | null;      // REQUIRED si estChefPoste === true - max 255 caractères
  dateAffectationChef?: string | null;  // OPTIONAL - format: 'YYYY-MM-DD'
}

/**
 * Exemple d'utilisation dans le service Angular
 */
export class MilitaireService {
  
  createMilitaire(payload: CreateMilitairePayload) {
    // Préparer les données
    const data: CreateMilitairePayload = {
      // Champs obligatoires
      nom: payload.nom,
      prenom: payload.prenom,
      grade: payload.grade,
      posteAffectation: payload.posteAffectation,
      
      // Champs optionnels
      matricule: payload.matricule || null,
      email: payload.email || null,
      telephone: payload.telephone || null,
      statutCompte: payload.statutCompte || 'actif',
      statut: payload.statut || null,
      unite: payload.unite || null,
      dateNaissance: payload.dateNaissance || null,
      photo: payload.photo || null,
      notes: payload.notes || null,
      chefPosteId: payload.chefPosteId || null,
      
      // Champs chef de poste
      estChefPoste: payload.estChefPoste || false,
      posteChef: payload.posteChef || null,
      dateAffectationChef: payload.dateAffectationChef || null,
    };
    
    // IMPORTANT: estChefPoste doit être un booléen, pas une chaîne
    // Si vous avez une checkbox, utilisez directement la valeur booléenne
    // Si vous avez un string, convertissez-le:
    if (typeof data.estChefPoste === 'string') {
      data.estChefPoste = data.estChefPoste === 'true' || data.estChefPoste === '1';
    }
    
    return this.http.post('/api/register/militaire', data);
  }
}

/**
 * Exemple d'objet complet à envoyer
 */
export const exemplePayload: CreateMilitairePayload = {
  nom: "Dupont",
  prenom: "Jean",
  grade: "Sergent",
  posteAffectation: "Garde principale",
  email: "jean.dupont@mailinator.com",
  telephone: "771234567",
  statutCompte: "actif",
  statut: "En poste",
  unite: "1ère Compagnie",
  dateNaissance: "1990-05-15",
  photo: null,
  notes: "Militaire expérimenté",
  chefPosteId: 101,
  estChefPoste: true,  // ⚠️ IMPORTANT: booléen, pas string
  posteChef: "Poste de commandement",  // ⚠️ REQUIRED si estChefPoste === true
  dateAffectationChef: "2025-12-03"
};

/**
 * Exemple minimal (champs obligatoires uniquement)
 */
export const exempleMinimal: CreateMilitairePayload = {
  nom: "Dupont",
  prenom: "Jean",
  grade: "Sergent",
  posteAffectation: "Garde principale"
};

