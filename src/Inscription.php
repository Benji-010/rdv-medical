<?php
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/PatientService.php';

class Inscription
{
    public const MESSAGE_CONNU = 'Ce numéro est déjà enregistré à la clinique. Contactez la clinique pour activer votre compte.';

    // Renvoie la liste des erreurs (vide = inscription possible)
    public static function valider(array $d): array
    {
        $erreurs = PatientService::valider($d);

        $mdp = (string) ($d['mot_de_passe'] ?? '');
        if (strlen($mdp) < 8) {
            $erreurs[] = 'Le mot de passe doit contenir au moins 8 caractères.';
        } elseif (strlen($mdp) > 72) {
            $erreurs[] = 'Le mot de passe est trop long (72 caractères maximum).';
        }
        if ($mdp !== (string) ($d['mot_de_passe_confirmation'] ?? '')) {
            $erreurs[] = 'Les deux mots de passe ne sont pas identiques.';
        }

        return $erreurs;
    }

    // Crée la fiche patient et le compte ensemble, ou rien.
    // Un numéro déjà connu de la clinique est refusé : l'admin crée alors l'accès.
    public static function creer(array $d): int
    {
        $pdo = Database::getConnection();
        $tel = PatientService::normaliserTelephone($d['patient_telephone']);

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM patient WHERE patient_telephone = ?');
        $stmt->execute([$tel]);
        if ((int) $stmt->fetchColumn() > 0) {
            throw new RuntimeException(self::MESSAGE_CONNU);
        }

        try {
            $pdo->beginTransaction();

            $idPatient = PatientService::ajouter($d);
            $pdo->prepare("INSERT INTO utilisateur (utilisateur_login, utilisateur_mot_de_passe, utilisateur_role, id_patient)
                           VALUES (?, ?, 'patient', ?)")
                ->execute([$tel, password_hash($d['mot_de_passe'], PASSWORD_DEFAULT), $idPatient]);

            $pdo->commit();
            return $idPatient;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            // Numéro créé entre-temps par une autre demande (inscriptions simultanées)
            if ($e instanceof RuntimeException || ($e instanceof PDOException && $e->getCode() === '23000')) {
                throw new RuntimeException(self::MESSAGE_CONNU);
            }
            throw $e;
        }
    }
}