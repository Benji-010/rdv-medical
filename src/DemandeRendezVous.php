<?php
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/PatientService.php';
require_once __DIR__ . '/SalleService.php';
require_once __DIR__ . '/RendezVousService.php';

class DemandeRendezVous
{
    // Visiteur sans compte : retrouve ou crée la fiche patient, puis réserve.
    // Renvoie : id (ou null), erreurs, propositions.
    public static function soumettre(array $d): array
    {
        $erreurs = array_merge(PatientService::valider($d), self::erreursEquipement($d));
        if ($erreurs) {
            return ['id' => null, 'erreurs' => $erreurs, 'propositions' => []];
        }

        // Fiche patient : retrouvée par le téléphone (jamais modifiée), sinon créée
        $tel       = PatientService::normaliserTelephone($d['patient_telephone']);
        $idPatient = self::patientParTelephone($tel);
        $nouveau   = false;

        if ($idPatient === null) {
            try {
                $idPatient = PatientService::ajouter($d);
                $nouveau   = true;
            } catch (RuntimeException $e) {
                // Créée entre-temps par une autre demande
                $idPatient = self::patientParTelephone($tel);
                if ($idPatient === null) {
                    throw $e;
                }
            }
        }

        $resultat = self::reserver($idPatient, $d);

        // Demande refusée : on ne garde pas une fiche créée pour rien
        if (!$resultat['id']) {
            self::retirer($nouveau, $idPatient);
        }

        return $resultat;
    }

    // Patient connecté : son identité vient de la session, jamais du formulaire
    public static function soumettrePourPatient(int $idPatient, array $d): array
    {
        $erreurs = self::erreursEquipement($d);
        if ($erreurs) {
            return ['id' => null, 'erreurs' => $erreurs, 'propositions' => []];
        }

        return self::reserver($idPatient, $d);
    }

    private static function erreursEquipement(array $d): array
    {
        $equipement = trim($d['equipement_requis'] ?? '');
        if ($equipement !== '' && !in_array($equipement, SalleService::equipements(), true)) {
            return ['Le type de consultation est invalide.'];
        }
        return [];
    }

    // Choisit une salle libre et enregistre le rendez-vous « En attente »
    private static function reserver(int $idPatient, array $d): array
    {
        $pdo        = Database::getConnection();
        $equipement = trim($d['equipement_requis'] ?? '');

        // Salles possibles : celles qui ont l'équipement demandé, sinon les salles sans équipement d'abord
        $sql    = 'SELECT id_salle FROM salle';
        $params = [];
        if ($equipement !== '') {
            $sql .= ' WHERE salle_equipement = ?';
            $params[] = $equipement;
        }
        $stmt = $pdo->prepare($sql . ' ORDER BY salle_equipement IS NULL DESC, salle_nom');
        $stmt->execute($params);
        $salles = $stmt->fetchAll(PDO::FETCH_COLUMN);

        if (!$salles) {
            return ['id' => null, 'propositions' => [],
                    'erreurs' => ['Aucune salle n’est disponible pour ce type de consultation.']];
        }

        // La première salle qui accepte le créneau est retenue
        $dernier = [];
        foreach ($salles as $idSalle) {
            try {
                $id = RendezVousService::creer([
                    'id_patient'        => $idPatient,
                    'id_medecin'        => $d['id_medecin'] ?? 0,
                    'id_salle'          => $idSalle,
                    'id_tranche'        => $d['id_tranche'] ?? 0,
                    'rdv_date'          => $d['rdv_date'] ?? '',
                    'rdv_heure_debut'   => $d['rdv_heure_debut'] ?? '',
                    'equipement_requis' => $equipement,
                ], 'En attente');

                return ['id' => $id, 'erreurs' => [], 'propositions' => []];
            } catch (RendezVousRefuse $e) {
                $dernier = $e->erreurs();
            }
        }

        // Erreurs de saisie (date passée, durée invalide...) : montrées telles quelles
        $directes = array_values(array_filter(
            $dernier,
            fn($m) => preg_match('/futur|invalide|minuit|n’existe pas/u', $m)
        ));
        if ($directes) {
            return ['id' => null, 'erreurs' => $directes, 'propositions' => []];
        }

        // Sinon message neutre (sans détail interne) et créneaux proposés
        $brut = RendezVousService::alternatives([
            'id_medecin'        => $d['id_medecin'] ?? 0,
            'id_salle'          => $salles[0],
            'id_tranche'        => $d['id_tranche'] ?? 0,
            'rdv_date'          => $d['rdv_date'] ?? '',
            'equipement_requis' => $equipement,
        ], 12);

        $propositions = [];
        foreach ($brut as $p) {
            $propositions[$p['date'] . ' ' . $p['heure']] = ['date' => $p['date'], 'heure' => $p['heure']];
        }

        return [
            'id'           => null,
            'erreurs'      => ['Ce créneau n’est pas disponible pour ce médecin. Choisissez un autre horaire ou l’un des créneaux proposés.'],
            'propositions' => array_slice(array_values($propositions), 0, 5),
        ];
    }

    private static function patientParTelephone(string $tel): ?int
    {
        $stmt = Database::getConnection()->prepare('SELECT id_patient FROM patient WHERE patient_telephone = ?');
        $stmt->execute([$tel]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    // Supprime une fiche patient créée par cette demande (elle n'a aucun rendez-vous)
    private static function retirer(bool $nouveau, int $idPatient): void
    {
        if (!$nouveau) {
            return;
        }
        try {
            Database::getConnection()->prepare('DELETE FROM patient WHERE id_patient = ?')->execute([$idPatient]);
        } catch (PDOException $e) {
            // La fiche est déjà utilisée par un autre rendez-vous : on la garde
        }
    }
}