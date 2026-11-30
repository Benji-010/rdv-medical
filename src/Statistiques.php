<?php
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/DisponibiliteService.php';
require_once __DIR__ . '/RendezVousService.php';

class Statistiques
{
    private const FUSEAU = 'Africa/Kinshasa';
    private const MOIS   = ['Janv.', 'Févr.', 'Mars', 'Avr.', 'Mai', 'Juin', 'Juil.', 'Août', 'Sept.', 'Oct.', 'Nov.', 'Déc.'];

    public static function periodes(): array
    {
        return ['annee' => 'Cette année', 'mois' => 'Ce mois', 'semaine' => 'Cette semaine'];
    }

    // Renvoie [date de début, date de fin, clé validée]
    public static function bornes(string $cle): array
    {
        $fuseau = new DateTimeZone(self::FUSEAU);
        $auj    = new DateTime('today', $fuseau);

        if ($cle === 'semaine') {
            $du = (clone $auj)->modify('monday this week');
            $au = (clone $du)->modify('+6 days');
        } elseif ($cle === 'mois') {
            $du = new DateTime($auj->format('Y-m-01'), $fuseau);
            $au = (clone $du)->modify('last day of this month');
        } else {
            $cle = 'annee';
            $du  = new DateTime($auj->format('Y-01-01'), $fuseau);
            $au  = new DateTime($auj->format('Y-12-31'), $fuseau);
        }

        return [$du->format('Y-m-d'), $au->format('Y-m-d'), $cle];
    }

    private static function compter(string $sql, array $params = []): int
    {
        $stmt = Database::getConnection()->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public static function nombrePatients(): int
    {
        return self::compter('SELECT COUNT(*) FROM patient');
    }

    public static function nombreMedecins(): int
    {
        return self::compter('SELECT COUNT(*) FROM medecin');
    }

    public static function enAttente(): int
    {
        return self::compter("SELECT COUNT(*) FROM rendez_vous WHERE rdv_statut = 'En attente'");
    }

    public static function totalRendezVous(string $du, string $au): int
    {
        return self::compter('SELECT COUNT(*) FROM rendez_vous WHERE rdv_date BETWEEN ? AND ?', [$du, $au]);
    }

    // Nombre de rendez-vous par statut sur la période (0 si aucun)
    public static function parStatut(string $du, string $au): array
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT rdv_statut, COUNT(*) FROM rendez_vous WHERE rdv_date BETWEEN ? AND ? GROUP BY rdv_statut'
        );
        $stmt->execute([$du, $au]);
        $lignes = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

        $resultat = [];
        foreach (RendezVousService::STATUTS as $statut) {
            $resultat[$statut] = (int) ($lignes[$statut] ?? 0);
        }
        return $resultat;
    }

    // Rendez-vous non annulés des $nb derniers mois : [['libelle' => ..., 'total' => ...], ...]
    public static function parMois(int $nb = 6): array
    {
        $courant = new DateTime('first day of this month 00:00', new DateTimeZone(self::FUSEAU));
        $courant->modify('-' . ($nb - 1) . ' months');
        $depart = $courant->format('Y-m-d');

        $mois = [];
        for ($i = 0; $i < $nb; $i++) {
            $mois[$courant->format('Y-m')] = ['libelle' => self::MOIS[(int) $courant->format('n') - 1], 'total' => 0];
            $courant->modify('+1 month');
        }

        $stmt = Database::getConnection()->prepare(
            "SELECT DATE_FORMAT(rdv_date, '%Y-%m') AS mois, COUNT(*) FROM rendez_vous
             WHERE rdv_statut <> 'Annulé' AND rdv_date >= ? GROUP BY mois"
        );
        $stmt->execute([$depart]);
        foreach ($stmt->fetchAll(PDO::FETCH_KEY_PAIR) as $cle => $total) {
            if (isset($mois[$cle])) {
                $mois[$cle]['total'] = (int) $total;
            }
        }

        return array_values($mois);
    }

    // Charge de travail : rendez-vous non annulés et minutes planifiées par médecin
    public static function chargeMedecins(string $du, string $au, int $limite = 10): array
    {
        $limite = max(1, $limite);

        $stmt = Database::getConnection()->prepare(
            "SELECT m.id_medecin, m.medecin_prenom, m.medecin_nom, m.medecin_postnom, m.medecin_specialite,
                    COUNT(r.id_rdv) AS nb,
                    COALESCE(SUM((TIME_TO_SEC(r.rdv_heure_fin) - TIME_TO_SEC(r.rdv_heure_debut)) / 60), 0) AS minutes
             FROM medecin m
             LEFT JOIN rendez_vous r ON r.id_medecin = m.id_medecin AND r.rdv_statut <> 'Annulé'
                                    AND r.rdv_date BETWEEN ? AND ?
             GROUP BY m.id_medecin, m.medecin_prenom, m.medecin_nom, m.medecin_postnom, m.medecin_specialite
             ORDER BY minutes DESC, m.medecin_nom
             LIMIT $limite"
        );
        $stmt->execute([$du, $au]);

        $lignes = $stmt->fetchAll();
        foreach ($lignes as &$l) {
            $l['nb']      = (int) $l['nb'];
            $l['minutes'] = (int) $l['minutes'];
        }
        return $lignes;
    }

    // Taux d'occupation : minutes planifiées / minutes d'ouverture de la salle sur la période
    public static function occupationSalles(string $du, string $au, int $limite = 10): array
    {
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare(
            "SELECT s.id_salle, s.salle_nom, s.salle_equipement,
                    COUNT(r.id_rdv) AS nb,
                    COALESCE(SUM((TIME_TO_SEC(r.rdv_heure_fin) - TIME_TO_SEC(r.rdv_heure_debut)) / 60), 0) AS minutes
             FROM salle s
             LEFT JOIN rendez_vous r ON r.id_salle = s.id_salle AND r.rdv_statut <> 'Annulé'
                                    AND r.rdv_date BETWEEN ? AND ?
             GROUP BY s.id_salle, s.salle_nom, s.salle_equipement"
        );
        $stmt->execute([$du, $au]);
        $salles = $stmt->fetchAll();

        // Horaires d'ouverture actifs, rangés par jour de la semaine
        $horaires = [];
        $requete  = $pdo->query(
            "SELECT id_salle, disponibilite_salle_jour AS jour,
                    disponibilite_salle_heure_debut AS debut, disponibilite_salle_heure_fin AS fin,
                    disponibilite_salle_valide_du AS valide_du, disponibilite_salle_valide_au AS valide_au
             FROM disponibilite_salle WHERE disponibilite_salle_statut = 'Ouverte'"
        );
        foreach ($requete->fetchAll() as $h) {
            $horaires[$h['jour']][] = $h;
        }

        // Minutes d'ouverture de chaque salle, jour par jour sur la période
        $ouverture = [];
        $jours     = DisponibiliteService::jours();
        $jour      = new DateTime($du);
        $fin       = new DateTime($au);
        for (; $jour <= $fin; $jour->modify('+1 day')) {
            $nom  = $jours[(int) $jour->format('N') - 1];
            $date = $jour->format('Y-m-d');
            foreach ($horaires[$nom] ?? [] as $h) {
                if ($h['valide_du'] <= $date && $h['valide_au'] >= $date) {
                    $ouverture[$h['id_salle']] = ($ouverture[$h['id_salle']] ?? 0)
                        + self::minutes($h['fin']) - self::minutes($h['debut']);
                }
            }
        }

        foreach ($salles as &$s) {
            $s['nb']        = (int) $s['nb'];
            $s['minutes']   = (int) $s['minutes'];
            $s['ouverture'] = $ouverture[$s['id_salle']] ?? 0;
            $s['taux']      = $s['ouverture'] > 0 ? min(100, (int) round($s['minutes'] / $s['ouverture'] * 100)) : 0;
        }
        unset($s);

        usort($salles, fn($a, $b) => [$b['taux'], $b['minutes']] <=> [$a['taux'], $a['minutes']]);
        return array_slice($salles, 0, max(1, $limite));
    }

    private static function minutes(string $heure): int
    {
        return ((int) substr($heure, 0, 2)) * 60 + (int) substr($heure, 3, 2);
    }
}