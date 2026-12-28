<?php
if (PHP_SAPI !== 'cli') {
    exit('Ce script se lance uniquement depuis le terminal.');
}

require __DIR__ . '/../src/PatientService.php';

function saisir(string $question): string
{
    echo $question;
    return trim(fgets(STDIN));
}

$d = [
    'patient_nom'       => saisir('Nom : '),
    'patient_postnom'   => saisir('Postnom : '),
    'patient_prenom'    => saisir('Prénom : '),
    'patient_sexe'      => strtoupper(saisir('Sexe (M ou F) : ')),
    'patient_telephone' => saisir('Téléphone : '),
];
$motDePasse = saisir('Mot de passe (8 caractères minimum) : ');

$erreurs = PatientService::valider($d);
if (strlen($motDePasse) < 8) {
    $erreurs[] = 'Le mot de passe est trop court (8 caractères minimum).';
}
if ($erreurs) {
    exit(implode("\n", $erreurs) . "\n");
}

$pdo = Database::getConnection();
$tel = PatientService::normaliserTelephone($d['patient_telephone']);

try {
    // Fiche patient et compte créés ensemble, ou rien
    $pdo->beginTransaction();
    $idPatient = PatientService::ajouter($d);
    $pdo->prepare("INSERT INTO utilisateur (utilisateur_login, utilisateur_mot_de_passe, utilisateur_role, id_patient)
                   VALUES (?, ?, 'patient', ?)")
        ->execute([$tel, password_hash($motDePasse, PASSWORD_DEFAULT), $idPatient]);
    $pdo->commit();

    echo "Compte créé. Identifiant de connexion : $tel\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo $e instanceof RuntimeException ? $e->getMessage() . "\n" : "Erreur : le compte n'a pas pu être créé.\n";
}