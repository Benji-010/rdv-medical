<?php
// Lecture seule : explique pourquoi aucun créneau n'est proposé
if (PHP_SAPI !== 'cli') {
    exit('Ce script se lance uniquement depuis le terminal.');
}

require __DIR__ . '/../../src/MedecinService.php';
require __DIR__ . '/../../src/SalleService.php';
require __DIR__ . '/../../src/DisponibiliteService.php';
require __DIR__ . '/../../src/RendezVousService.php';

$pdo = Database::getConnection();

if (!isset($argv[1])) {
    echo "Médecins enregistrés :\n";
    foreach (MedecinService::lister('', '', 1000) as $m) {
        echo "  {$m['id_medecin']} : Dr {$m['medecin_prenom']} {$m['medecin_nom']} ({$m['medecin_specialite']})\n";
    }
    exit("\nRelancez avec : php.exe database/tests/diagnostic-creneaux.php <id_medecin> [AAAA-MM-JJ] [minutes]\n");
}

$idMedecin = (int) $argv[1];
$date      = $argv[2] ?? date('Y-m-d');
$minutes   = (int) ($argv[3] ?? 30);

$medecin = MedecinService::trouver($idMedecin);
if ($medecin === null) {
    exit("Médecin introuvable.\n");
}

$stmt = $pdo->prepare('SELECT id_tranche FROM tranche_horaire WHERE tranche_minutes = ?');
$stmt->execute([$minutes]);
$idTranche = (int) $stmt->fetchColumn();
if (!$idTranche) {
    exit("Durée inconnue : choisissez 30, 45, 60, 90 ou 120.\n");
}

echo "Dr {$medecin['medecin_prenom']} {$medecin['medecin_nom']}, à partir du $date, durée $minutes min\n";

echo "\n== Horaires du médecin ==\n";
$horaires = DisponibiliteService::horaires('medecin', $idMedecin);
if (!$horaires) {
    echo "  AUCUN horaire enregistré : aucun créneau ne peut être proposé.\n";
}
foreach ($horaires as $l) {
    echo "  {$l['jour']} " . substr($l['heure_debut'], 0, 5) . '-' . substr($l['heure_fin'], 0, 5)
       . ", valable du {$l['valide_du']} au {$l['valide_au']} [{$l['statut']}]\n";
}

echo "\n== Absences du médecin ==\n";
$absences = DisponibiliteService::absences('medecin', $idMedecin);
if (!$absences) {
    echo "  aucune\n";
}
foreach ($absences as $l) {
    echo "  du {$l['date_debut']} " . substr($l['heure_debut'], 0, 5) . " au {$l['date_fin']} "
       . substr($l['heure_fin'], 0, 5) . " ({$l['motif']}) [{$l['statut']}]\n";
}

echo "\n== Salles ==\n";
$salles = SalleService::lister('', '', 1000);
foreach ($salles as $s) {
    $hs = DisponibiliteService::horaires('salle', (int) $s['id_salle']);
    $resume = $hs
        ? implode(', ', array_map(fn($l) => substr($l['jour'], 0, 3) . ' ' . substr($l['heure_debut'], 0, 5) . '-'
            . substr($l['heure_fin'], 0, 5) . " [{$l['statut']}, jusqu'au {$l['valide_au']}]", $hs))
        : 'AUCUN horaire';
    echo "  {$s['salle_nom']} (" . ($s['salle_equipement'] ?? 'aucun équipement') . ") : $resume\n";
}

echo "\n== Créneaux libres sur 8 jours ==\n";
$total = 0;
for ($i = 0; $i <= 7; $i++) {
    $jour = date('Y-m-d', strtotime("$date +$i days"));
    foreach ($salles as $s) {
        $libres = RendezVousService::creneauxLibres($idMedecin, (int) $s['id_salle'], $idTranche, $jour);
        $total += count($libres);
        if ($libres) {
            echo "  $jour | {$s['salle_nom']} | " . count($libres) . ' créneaux (' . implode(', ', array_slice($libres, 0, 4)) . "...)\n";
        }
    }
}

if ($total === 0) {
    echo "  Aucun créneau libre.\n\n== Raisons des refus (heures testées de 08:00 à 16:30) ==\n";

    $raisons = [];
    foreach (array_slice($salles, 0, 3) as $s) {
        for ($i = 0; $i <= 7; $i++) {
            $jour = date('Y-m-d', strtotime("$date +$i days"));
            for ($min = 480; $min <= 990; $min += 30) {
                $erreurs = RendezVousService::verifier([
                    'id_medecin' => $idMedecin, 'id_salle' => (int) $s['id_salle'], 'id_tranche' => $idTranche,
                    'rdv_date' => $jour, 'rdv_heure_debut' => sprintf('%02d:%02d', intdiv($min, 60), $min % 60),
                ], null, false);

                foreach ($erreurs as $msg) {
                    $cle = $s['salle_nom'] . ' : ' . preg_replace('/\d{2}:\d{2}/', 'HH:MM', $msg);
                    $raisons[$cle] = ($raisons[$cle] ?? 0) + 1;
                }
            }
        }
    }
    arsort($raisons);
    foreach ($raisons as $msg => $n) {
        echo "  {$n} x $msg\n";
    }
}