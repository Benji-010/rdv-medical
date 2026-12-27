<?php
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/DisponibiliteService.php';

// Refus d'un rendez-vous : porte la liste des raisons
class RendezVousRefuse extends RuntimeException
{
    private array $erreurs;

    public function __construct(array $erreurs)
    {
        parent::__construct(implode(' ', $erreurs));
        $this->erreurs = $erreurs;
    }

    public function erreurs(): array
    {
        return $this->erreurs;
    }
}

class RendezVousService
{
    private const FUSEAU = 'Africa/Kinshasa';

    // Écart entre deux heures de début proposées (en minutes)
    private const PAS_MINUTES = 30;

    public const STATUTS = ['En attente', 'Confirmé', 'Reporté', 'Annulé', 'Terminé'];

    // Statuts d'un rendez-vous encore actif (qui peut être reporté ou annulé)
    private const MODIFIABLES = ['En attente', 'Confirmé', 'Reporté'];

    public static function verifier(array $d, ?int $ignorer = null, bool $verifierPatient = true): array
    {
        return self::analyser($d, $ignorer, $verifierPatient)['erreurs'];
    }

    public static function trouver(int $id): ?array
    {
        $stmt = Database::getConnection()->prepare('SELECT * FROM rendez_vous WHERE id_rdv = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    // Heures de début possibles ce jour-là (format HH:MM) pour ce médecin, cette salle et cette durée
    public static function creneauxLibres(int $idMedecin, int $idSalle, int $idTranche, string $date,
                                          string $equipement = '', ?int $ignorer = null): array
    {
        $pdo   = Database::getConnection();
        $objet = DateTime::createFromFormat('Y-m-d', $date);
        if (!$objet || $objet->format('Y-m-d') !== $date) {
            return [];
        }
        $jour = DisponibiliteService::jours()[(int) $objet->format('N') - 1];

        $stmt = $pdo->prepare('SELECT tranche_minutes FROM tranche_horaire WHERE id_tranche = ?');
        $stmt->execute([$idTranche]);
        $duree = (int) $stmt->fetchColumn();
        if ($duree <= 0) {
            return [];
        }

        // On ne teste que les heures comprises dans les horaires actifs du médecin
        $stmt = $pdo->prepare(
            "SELECT disponibilite_medecin_heure_debut AS debut, disponibilite_medecin_heure_fin AS fin
             FROM disponibilite_medecin
             WHERE id_medecin = ? AND disponibilite_medecin_jour = ? AND disponibilite_medecin_statut = 'Actif'
               AND disponibilite_medecin_valide_du <= ? AND disponibilite_medecin_valide_au >= ?"
        );
        $stmt->execute([$idMedecin, $jour, $date, $date]);

        $libres = [];
        foreach ($stmt->fetchAll() as $plage) {
            $fin = self::enMinutes($plage['fin']);
            for ($m = self::enMinutes($plage['debut']); $m + $duree <= $fin; $m += self::PAS_MINUTES) {
                $heure   = self::enHeure($m);
                $erreurs = self::verifier([
                    'id_medecin' => $idMedecin, 'id_salle' => $idSalle, 'id_tranche' => $idTranche,
                    'rdv_date' => $date, 'rdv_heure_debut' => $heure, 'equipement_requis' => $equipement,
                ], $ignorer, false);

                if (!$erreurs) {
                    $libres[$heure] = $heure;
                }
            }
        }

        ksort($libres);
        return array_values($libres);
    }

    // Propose d'autres créneaux (même médecin) quand une demande est refusée : la salle demandée

    public static function alternatives(array $d, int $max = 6, int $jours = 7): array
    {
        $requis = trim($d['equipement_requis'] ?? '');
        $voulue = (int) ($d['id_salle'] ?? 0);

        $salles = Database::getConnection()
            ->query('SELECT id_salle, salle_nom FROM salle ORDER BY salle_nom')
            ->fetchAll();
        usort($salles, fn($a, $b) => ((int) $b['id_salle'] === $voulue) <=> ((int) $a['id_salle'] === $voulue));

        $fuseau = new DateTimeZone(self::FUSEAU);
        $depart = DateTime::createFromFormat('Y-m-d', trim($d['rdv_date'] ?? '')) ?: new DateTime('today', $fuseau);

        $propositions = [];
        for ($i = 0; $i <= $jours; $i++) {
            $date = (clone $depart)->modify("+$i days")->format('Y-m-d');

            foreach ($salles as $s) {
                $heures = self::creneauxLibres((int) ($d['id_medecin'] ?? 0), (int) $s['id_salle'],
                    (int) ($d['id_tranche'] ?? 0), $date, $requis);

                foreach (array_slice($heures, 0, 2) as $heure) {
                    $propositions[] = ['date' => $date, 'heure' => $heure,
                                       'id_salle' => (int) $s['id_salle'], 'salle' => $s['salle_nom']];
                    if (count($propositions) >= $max) {
                        return $propositions;
                    }
                }
            }
        }

        return $propositions;
    }

    // Crée un rendez-vous et renvoie son numéro. Lance RendezVousRefuse si une règle n'est pas respectée
    public static function creer(array $d, string $statut = 'En attente', int $pauseTestMs = 0): int
    {
        if (!in_array($statut, self::STATUTS, true)) {
            throw new InvalidArgumentException('Statut invalide.');
        }

        return self::transaction((int) ($d['id_medecin'] ?? 0), (int) ($d['id_salle'] ?? 0),
            function () use ($d, $statut, $pauseTestMs) {
                $r = self::analyser($d, null);
                if ($r['erreurs']) {
                    throw new RendezVousRefuse($r['erreurs']);
                }

                if ($pauseTestMs > 0) {
                    usleep($pauseTestMs * 1000);
                }

                $pdo  = Database::getConnection();
                $stmt = $pdo->prepare(
                    'INSERT INTO rendez_vous (rdv_date, rdv_heure_debut, rdv_heure_fin, rdv_statut,
                                              id_patient, id_medecin, id_salle, id_tranche)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $r['date'], $r['debut'], $r['fin'], $statut,
                    (int) $d['id_patient'], (int) $d['id_medecin'], (int) $d['id_salle'], (int) $d['id_tranche'],
                ]);
                return (int) $pdo->lastInsertId();
            });
    }

    // Confirme un rendez-vous en attente ou reporté, après avoir revérifié toutes les règles
    public static function confirmer(int $id): void
    {
        $rdv     = self::trouver($id);
        $message = 'Seul un rendez-vous en attente ou reporté peut être confirmé.';

        if ($rdv === null) {
            throw new RuntimeException('Ce rendez-vous n’existe pas.');
        }
        if (!in_array($rdv['rdv_statut'], ['En attente', 'Reporté'], true)) {
            throw new RuntimeException($message);
        }

        self::transaction((int) $rdv['id_medecin'], (int) $rdv['id_salle'],
            function () use ($id, $rdv, $message) {
                $actuel = self::verrouillerRdv($id);

                if ($actuel === null || !in_array($actuel['rdv_statut'], ['En attente', 'Reporté'], true)) {
                    throw new RuntimeException($message);
                }
                if ((int) $actuel['id_medecin'] !== (int) $rdv['id_medecin']
                    || (int) $actuel['id_salle'] !== (int) $rdv['id_salle']) {
                    throw new RuntimeException('Le rendez-vous vient d’être modifié. Réessayez.');
                }

                $r = self::analyser(self::donneesDe($actuel), $id);
                if ($r['erreurs']) {
                    throw new RendezVousRefuse($r['erreurs']);
                }

                $stmt = Database::getConnection()->prepare(
                    "UPDATE rendez_vous SET rdv_statut = 'Confirmé' WHERE id_rdv = ?"
                );
                $stmt->execute([$id]);
            });
    }

    // Déplace un rendez-vous actif. $nouveau accepte : rdv_date, rdv_heure_debut,
    // et facultativement id_tranche, id_medecin, id_salle (sinon inchangés).
    public static function reporter(int $id, array $nouveau): void
    {
        $rdv = self::trouver($id);
        if ($rdv === null) {
            throw new RuntimeException('Ce rendez-vous n’existe pas.');
        }

        $champs = array_intersect_key(
            $nouveau,
            array_flip(['rdv_date', 'rdv_heure_debut', 'id_tranche', 'id_medecin', 'id_salle'])
        );
        $d = array_merge(self::donneesDe($rdv), $champs);

        self::transaction((int) $d['id_medecin'], (int) $d['id_salle'],
            function () use ($id, $d) {
                $actuel = self::verrouillerRdv($id);
                if ($actuel === null || !in_array($actuel['rdv_statut'], self::MODIFIABLES, true)) {
                    throw new RuntimeException('Seul un rendez-vous en attente, confirmé ou reporté peut être reporté.');
                }

                // Le rendez-vous lui-même n'est pas compté comme un conflit
                $r = self::analyser($d, $id);
                if ($r['erreurs']) {
                    throw new RendezVousRefuse($r['erreurs']);
                }

                $stmt = Database::getConnection()->prepare(
                    "UPDATE rendez_vous
                     SET rdv_date = ?, rdv_heure_debut = ?, rdv_heure_fin = ?, rdv_statut = 'Reporté',
                         id_medecin = ?, id_salle = ?, id_tranche = ?
                     WHERE id_rdv = ?"
                );
                $stmt->execute([
                    $r['date'], $r['debut'], $r['fin'],
                    (int) $d['id_medecin'], (int) $d['id_salle'], (int) $d['id_tranche'], $id,
                ]);
            });
    }

    // Annule un rendez-vous actif : le créneau redevient libre
    public static function annuler(int $id): void
    {
        $stmt = Database::getConnection()->prepare(
            "UPDATE rendez_vous SET rdv_statut = 'Annulé'
             WHERE id_rdv = ? AND rdv_statut IN ('En attente', 'Confirmé', 'Reporté')"
        );
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            throw new RuntimeException('Ce rendez-vous ne peut pas être annulé (introuvable, déjà annulé ou terminé).');
        }
    }

    // Annulation par le patient : seulement son propre rendez-vous, encore actif et pas encore passé.
    // La vérification du propriétaire est dans la requête elle-même (aucune fuite d'information).
    public static function annulerPourPatient(int $id, int $idPatient): void
    {
        $maintenant = (new DateTime('now', new DateTimeZone(self::FUSEAU)))->format('Y-m-d H:i:s');

        $stmt = Database::getConnection()->prepare(
            "UPDATE rendez_vous SET rdv_statut = 'Annulé'
             WHERE id_rdv = ? AND id_patient = ?
               AND rdv_statut IN ('En attente', 'Confirmé', 'Reporté')
               AND TIMESTAMP(rdv_date, rdv_heure_debut) > ?"
        );
        $stmt->execute([$id, $idPatient, $maintenant]);

        if ($stmt->rowCount() === 0) {
            throw new RuntimeException('Ce rendez-vous ne peut pas être annulé.');
        }
    }

    // Exécute $action dans une transaction, après avoir verrouillé le médecin puis la salle
    // (toujours dans cet ordre, pour éviter les blocages mutuels). Un second utilisateur
    // qui vise le même médecin ou la même salle attend ici la fin du premier.
    private static function transaction(int $idMedecin, int $idSalle, callable $action)
    {
        $pdo = Database::getConnection();

        // Chaque lecture voit les données validées par les autres transactions
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $pdo->beginTransaction();

        try {
            foreach ([['medecin', 'id_medecin', $idMedecin], ['salle', 'id_salle', $idSalle]] as [$table, $cle, $id]) {
                $stmt = $pdo->prepare("SELECT $cle FROM $table WHERE $cle = ? FOR UPDATE");
                $stmt->execute([$id]);
            }

            $resultat = $action();
            $pdo->commit(); // libère les verrous
            return $resultat;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    // Relit un rendez-vous en le verrouillant (dans une transaction)
    private static function verrouillerRdv(int $id): ?array
    {
        $stmt = Database::getConnection()->prepare('SELECT * FROM rendez_vous WHERE id_rdv = ? FOR UPDATE');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    // Champs de vérification d'un rendez-vous déjà enregistré
    private static function donneesDe(array $rdv): array
    {
        return [
            'id_patient'      => $rdv['id_patient'],
            'id_medecin'      => $rdv['id_medecin'],
            'id_salle'        => $rdv['id_salle'],
            'id_tranche'      => $rdv['id_tranche'],
            'rdv_date'        => $rdv['rdv_date'],
            'rdv_heure_debut' => $rdv['rdv_heure_debut'],
        ];
    }

    private static function enMinutes(string $heure): int
    {
        return ((int) substr($heure, 0, 2)) * 60 + (int) substr($heure, 3, 2);
    }

    private static function enHeure(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    // Vérifie tout et calcule l'heure de fin
    private static function analyser(array $d, ?int $ignorer, bool $verifierPatient = true): array
    {
        $pdo     = Database::getConnection();
        $erreurs = [];

        $idPatient = (int) ($d['id_patient'] ?? 0);
        $idMedecin = (int) ($d['id_medecin'] ?? 0);
        $idSalle   = (int) ($d['id_salle'] ?? 0);
        $idTranche = (int) ($d['id_tranche'] ?? 0);

        if ($verifierPatient && !self::existe('patient', 'id_patient', $idPatient)) {
            $erreurs[] = 'Le patient n’existe pas.';
        }
        if (!self::existe('medecin', 'id_medecin', $idMedecin)) {
            $erreurs[] = 'Le médecin n’existe pas.';
        }
        if (!self::existe('salle', 'id_salle', $idSalle)) {
            $erreurs[] = 'La salle n’existe pas.';
        }

        $stmt = $pdo->prepare('SELECT tranche_minutes FROM tranche_horaire WHERE id_tranche = ?');
        $stmt->execute([$idTranche]);
        $minutes = $stmt->fetchColumn();
        if ($minutes === false) {
            $erreurs[] = 'La durée choisie est invalide.';
        }

        $date  = trim($d['rdv_date'] ?? '');
        $objet = DateTime::createFromFormat('Y-m-d', $date);
        if (!$objet || $objet->format('Y-m-d') !== $date) {
            $erreurs[] = 'La date est invalide.';
        }

        $heure = trim($d['rdv_heure_debut'] ?? '');
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $heure)) {
            $erreurs[] = 'L’heure est invalide.';
        }

        if ($erreurs) {
            return ['erreurs' => $erreurs];
        }

        $fuseau = new DateTimeZone(self::FUSEAU);
        $debut  = new DateTime($date . ' ' . substr($heure, 0, 5) . ':00', $fuseau);
        $fin    = (clone $debut)->modify('+' . (int) $minutes . ' minutes');

        if ($fin->format('Y-m-d') !== $date) {
            return ['erreurs' => ['Le rendez-vous doit se terminer avant minuit.']];
        }
        if ($debut <= new DateTime('now', $fuseau)) {
            return ['erreurs' => ['Le rendez-vous doit être fixé dans le futur.']];
        }

        $hd      = $debut->format('H:i:s');
        $hf      = $fin->format('H:i:s');
        $dtDebut = $debut->format('Y-m-d H:i:s');
        $dtFin   = $fin->format('Y-m-d H:i:s');
        $jour    = DisponibiliteService::jours()[(int) $debut->format('N') - 1];
        $plage   = substr($hd, 0, 5) . ' à ' . substr($hf, 0, 5);
        $ignorer = $ignorer ?? 0;

        // Médecin (C1 à C5) puis salle (C6 à C9), même logique pour les deux
        foreach (['medecin' => $idMedecin, 'salle' => $idSalle] as $cible => $id) {
            $medecin = $cible === 'medecin';
            $sujet   = $medecin ? 'Le médecin' : 'La salle';

            if (!self::couvert($cible, $id, $jour, $date, $hd, $hf)) {
                $erreurs[] = "$sujet n’est pas disponible le $jour de $plage (hors de ses horaires).";
            }
            if (self::absent($cible, $id, $dtDebut, $dtFin)) {
                $erreurs[] = $medecin
                    ? 'Le médecin est absent à ce moment (congé, absence, réunion ou formation).'
                    : 'La salle est fermée à ce moment (maintenance ou fermeture).';
            }
            $conflit = self::occupe($cible, $id, $date, $hd, $hf, $ignorer);
            if ($conflit) {
                $erreurs[] = "$sujet a déjà un rendez-vous de " . substr($conflit['rdv_heure_debut'], 0, 5)
                           . ' à ' . substr($conflit['rdv_heure_fin'], 0, 5) . ' ce jour-là.';
            }
        }

        // C10 : équipement exigé par la consultation (contrôlé ici, non enregistré)
        $requis = trim($d['equipement_requis'] ?? '');
        if ($requis !== '') {
            $stmt = $pdo->prepare('SELECT salle_equipement FROM salle WHERE id_salle = ?');
            $stmt->execute([$idSalle]);
            if ($stmt->fetchColumn() !== $requis) {
                $erreurs[] = "La salle choisie n’a pas l’équipement requis ($requis).";
            }
        }

        return ['erreurs' => $erreurs, 'date' => $date, 'debut' => $hd, 'fin' => $hf];
    }

    // Les noms de table et de colonne ci-dessous sont des constantes internes,
    // jamais une saisie de l'utilisateur.
    private static function existe(string $table, string $cle, int $id): bool
    {
        $stmt = Database::getConnection()->prepare("SELECT COUNT(*) FROM $table WHERE $cle = ?");
        $stmt->execute([$id]);
        return (int) $stmt->fetchColumn() > 0;
    }

    // Un horaire actif, valable ce jour-là, couvre-t-il tout le créneau ?
    private static function couvert(string $cible, int $id, string $jour, string $date, string $hd, string $hf): bool
    {
        [$table, $cle, $actif] = $cible === 'medecin'
            ? ['disponibilite_medecin', 'id_medecin', 'Actif']
            : ['disponibilite_salle', 'id_salle', 'Ouverte'];

        $stmt = Database::getConnection()->prepare(
            "SELECT COUNT(*) FROM $table
             WHERE $cle = ? AND {$table}_jour = ? AND {$table}_statut = ?
               AND {$table}_valide_du <= ? AND {$table}_valide_au >= ?
               AND {$table}_heure_debut <= ? AND {$table}_heure_fin >= ?"
        );
        $stmt->execute([$id, $jour, $actif, $date, $date, $hd, $hf]);
        return (int) $stmt->fetchColumn() > 0;
    }

    // Une absence ou fermeture non annulée chevauche-t-elle le créneau ?
    private static function absent(string $cible, int $id, string $dtDebut, string $dtFin): bool
    {
        $table = 'indisponibilite_' . $cible;
        $cle   = 'id_' . $cible;

        $stmt = Database::getConnection()->prepare(
            "SELECT COUNT(*) FROM $table
             WHERE $cle = ? AND {$table}_statut <> ?
               AND TIMESTAMP({$table}_date_debut, {$table}_heure_debut) < ?
               AND TIMESTAMP({$table}_date_fin, {$table}_heure_fin) > ?"
        );
        $stmt->execute([$id, 'Annulée', $dtFin, $dtDebut]);
        return (int) $stmt->fetchColumn() > 0;
    }

    // Un autre rendez-vous (non annulé) chevauche-t-il le créneau ?
    // Renvoie ses heures, ou null s'il n'y en a pas.
    private static function occupe(string $cible, int $id, string $date, string $hd, string $hf, int $ignorer): ?array
    {
        $cle = 'id_' . $cible;

        $stmt = Database::getConnection()->prepare(
            "SELECT rdv_heure_debut, rdv_heure_fin FROM rendez_vous
             WHERE $cle = ? AND rdv_date = ? AND rdv_statut <> ? AND id_rdv <> ?
               AND rdv_heure_debut < ? AND rdv_heure_fin > ?
             LIMIT 1"
        );
        $stmt->execute([$id, $date, 'Annulé', $ignorer, $hf, $hd]);
        return $stmt->fetch() ?: null;
    }
}