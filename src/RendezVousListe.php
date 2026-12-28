<?php
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/RendezVousService.php';

class RendezVousListe
{
    private const JOINTURES = 'FROM rendez_vous r
        JOIN patient p ON p.id_patient = r.id_patient
        JOIN medecin m ON m.id_medecin = r.id_medecin
        JOIN salle s ON s.id_salle = r.id_salle
        JOIN tranche_horaire t ON t.id_tranche = r.id_tranche';

    private const COLONNES = 'r.*, p.patient_nom, p.patient_postnom, p.patient_prenom,
        m.medecin_nom, m.medecin_postnom, m.medecin_prenom, s.salle_nom, t.tranche_minutes';

    // Filtres : recherche, id_medecin, id_salle, date (AAAA-MM-JJ), statut
    private static function filtre(array $f): array
    {
        $conditions = [];
        $params     = [];

        $recherche = trim($f['recherche'] ?? '');
        if ($recherche !== '') {
            $conditions[] = '(p.patient_nom LIKE ? OR p.patient_postnom LIKE ? OR p.patient_prenom LIKE ?
                              OR m.medecin_nom LIKE ? OR m.medecin_postnom LIKE ? OR m.medecin_prenom LIKE ?)';
            $motif = '%' . $recherche . '%';
            array_push($params, $motif, $motif, $motif, $motif, $motif, $motif);
        }
        if ((int) ($f['id_medecin'] ?? 0) > 0) {
            $conditions[] = 'r.id_medecin = ?';
            $params[]     = (int) $f['id_medecin'];
        }
        if ((int) ($f['id_salle'] ?? 0) > 0) {
            $conditions[] = 'r.id_salle = ?';
            $params[]     = (int) $f['id_salle'];
        }

        $date  = trim($f['date'] ?? '');
        $objet = DateTime::createFromFormat('Y-m-d', $date);
        if ($objet && $objet->format('Y-m-d') === $date) {
            $conditions[] = 'r.rdv_date = ?';
            $params[]     = $date;
        }
        if (in_array($f['statut'] ?? '', RendezVousService::STATUTS, true)) {
            $conditions[] = 'r.rdv_statut = ?';
            $params[]     = $f['statut'];
        }

        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
        return [$where, $params];
    }

    public static function lister(array $f, int $limite = 10, int $decalage = 0): array
    {
        [$where, $params] = self::filtre($f);

        // Forcés en entiers : leur insertion directe dans le SQL est sûre
        $limite   = max(1, $limite);
        $decalage = max(0, $decalage);

        $stmt = Database::getConnection()->prepare(
            'SELECT ' . self::COLONNES . ' ' . self::JOINTURES . " $where
             ORDER BY r.rdv_date DESC, r.rdv_heure_debut DESC
             LIMIT $limite OFFSET $decalage"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // Derniers rendez-vous enregistrés (les plus récemment créés d'abord)
    public static function recents(int $limite = 5): array
    {
        $limite = max(1, $limite);

        $stmt = Database::getConnection()->query(
            'SELECT ' . self::COLONNES . ' ' . self::JOINTURES . " ORDER BY r.id_rdv DESC LIMIT $limite"
        );
        return $stmt->fetchAll();
    }

    public static function compter(array $f = []): int
    {
        [$where, $params] = self::filtre($f);

        $stmt = Database::getConnection()->prepare('SELECT COUNT(*) ' . self::JOINTURES . " $where");
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    // Nombre de rendez-vous par statut, tous les statuts présents (0 si aucun)
    public static function parStatut(): array
    {
        $lignes = Database::getConnection()
            ->query('SELECT rdv_statut, COUNT(*) FROM rendez_vous GROUP BY rdv_statut')
            ->fetchAll(PDO::FETCH_KEY_PAIR);

        $resultat = [];
        foreach (RendezVousService::STATUTS as $statut) {
            $resultat[$statut] = (int) ($lignes[$statut] ?? 0);
        }
        return $resultat;
    }

        // Tous les rendez-vous d'un patient, du plus récent au plus ancien
    public static function duPatient(int $idPatient): array
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT r.*, m.medecin_nom, m.medecin_postnom, m.medecin_prenom, m.medecin_specialite,
                    s.salle_nom, t.tranche_minutes
             FROM rendez_vous r
             JOIN medecin m ON m.id_medecin = r.id_medecin
             JOIN salle s ON s.id_salle = r.id_salle
             JOIN tranche_horaire t ON t.id_tranche = r.id_tranche
             WHERE r.id_patient = ?
             ORDER BY r.rdv_date DESC, r.rdv_heure_debut DESC'
        );
        $stmt->execute([$idPatient]);
        return $stmt->fetchAll();
    }
}