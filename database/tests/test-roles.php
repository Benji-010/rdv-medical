<?php
if (PHP_SAPI !== 'cli') {
    exit('Ce script se lance uniquement depuis le terminal.');
}

require __DIR__ . '/../../src/PatientService.php';

$base  = 'http://localhost/rdv-medical/public/';
$pages = ['tableau-de-bord.php', 'patients.php', 'gestion-medecins.php', 'gestion-salles.php',
          'gestion-disponibilites.php', 'liste-rendez-vous.php', 'statistiques.php'];

function verif(string $titre, bool $ok): void
{
    echo ($ok ? '[OK] ' : '[ÉCHEC] ') . $titre . "\n";
}

// Requête HTTP sans suivre les redirections : on lit le code et la page de destination
function requete(string $url, string $jar, ?array $post = null): array
{
    $c = curl_init($url);
    curl_setopt_array($c, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar,
    ]);
    if ($post !== null) {
        curl_setopt($c, CURLOPT_POST, true);
        curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $reponse = curl_exec($c);
    if ($reponse === false) {
        exit("Apache ne répond pas : démarrez-le dans XAMPP.\n");
    }
    $code   = curl_getinfo($c, CURLINFO_HTTP_CODE);
    $taille = curl_getinfo($c, CURLINFO_HEADER_SIZE);
    curl_close($c);

    preg_match('/^Location:\s*(\S+)/mi', substr($reponse, 0, $taille), $m);
    return ['code' => $code, 'location' => $m[1] ?? '', 'corps' => substr($reponse, $taille)];
}

$pdo = Database::getConnection();
$tel = '+24382' . random_int(1000000, 9999999);
$idPatient = PatientService::ajouter(['patient_nom' => 'Test', 'patient_postnom' => 'Essai',
    'patient_prenom' => 'Pat', 'patient_sexe' => 'M', 'patient_telephone' => $tel]);
$pdo->prepare("INSERT INTO utilisateur (utilisateur_login, utilisateur_mot_de_passe, utilisateur_role, id_patient)
               VALUES (?, ?, 'patient', ?)")
    ->execute([$tel, password_hash('MotDePasse123', PASSWORD_DEFAULT), $idPatient]);
$jar = tempnam(sys_get_temp_dir(), 'jar');

try {
    foreach ($pages as $p) {
        $r = requete($base . $p, $jar);
        verif("Visiteur : $p renvoie vers la connexion", $r['code'] === 302 && str_contains($r['location'], 'login.php'));
    }

    $r = requete($base . 'login.php', $jar);
    preg_match('/name="csrf" value="([a-f0-9]+)"/', $r['corps'], $m);
    $r = requete($base . 'login.php', $jar, ['csrf' => $m[1] ?? '', 'identifiant' => $tel, 'mot_de_passe' => 'MotDePasse123']);
    verif('Connexion du patient acceptée', $r['code'] === 302);

    foreach ($pages as $p) {
        $r = requete($base . $p, $jar);
        verif("Patient connecté : $p refusé", $r['code'] === 302 && str_contains($r['location'], 'index.php'));
    }

    $r = requete($base . 'index.php', $jar);
    verif('Patient connecté : l’accueil reste accessible', $r['code'] === 200);
} finally {
    $pdo->prepare('DELETE FROM utilisateur WHERE id_patient = ?')->execute([$idPatient]);
    $pdo->prepare('DELETE FROM patient WHERE id_patient = ?')->execute([$idPatient]);
    @unlink($jar);
    echo "Nettoyé.\n";
}