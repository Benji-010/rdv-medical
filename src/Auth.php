<?php
require_once __DIR__ . '/Erreurs.php';
require_once __DIR__ . '/Database.php';

class Auth
{
    // Déconnexion automatique après 30 minutes sans activité
    private const INACTIVITE = 1800;

    public static function demarrerSession(): void
    {
        if (session_status() !== PHP_SESSION_NONE) {
            return;
        }

        self::envoyerEntetes();

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string) self::INACTIVITE);
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        ]);
        session_start();

        if (isset($_SESSION['derniere_activite']) && time() - $_SESSION['derniere_activite'] > self::INACTIVITE) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
        $_SESSION['derniere_activite'] = time();

        // Pages d'un utilisateur connecté : jamais gardées en cache par le navigateur
        if (isset($_SESSION['utilisateur_role']) && !headers_sent()) {
            header('Cache-Control: no-store');
        }
    }

    private static function envoyerEntetes(): void
    {
        if (headers_sent()) {
            return;
        }
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        header("Content-Security-Policy: frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
        header_remove('X-Powered-By');
    }

    public static function connecter(string $login, string $motDePasse): bool
    {
        self::demarrerSession();

        $stmt = Database::getConnection()->prepare(
            'SELECT id_utilisateur, utilisateur_login, utilisateur_mot_de_passe, utilisateur_role, id_patient
             FROM utilisateur WHERE utilisateur_login = ?'
        );
        $stmt->execute([$login]);
        $utilisateur = $stmt->fetch();

        // Même réponse pour un identifiant inconnu et un mauvais mot de passe
        if (!$utilisateur
            || !password_verify($motDePasse, $utilisateur['utilisateur_mot_de_passe'])) {
            return false;
        }

        session_regenerate_id(true);

        $_SESSION['id_utilisateur']    = (int) $utilisateur['id_utilisateur'];
        $_SESSION['utilisateur_login'] = $utilisateur['utilisateur_login'];
        $_SESSION['utilisateur_role']  = $utilisateur['utilisateur_role'];
        $_SESSION['id_patient']        = $utilisateur['id_patient'] !== null ? (int) $utilisateur['id_patient'] : null;

        return true;
    }

    // Rôle de l'utilisateur connecté ('admin' ou 'patient'), null si personne
    public static function role(): ?string
    {
        self::demarrerSession();
        return $_SESSION['utilisateur_role'] ?? null;
    }

    public static function estConnecte(): bool
    {
        return self::role() !== null;
    }

    public static function estAdmin(): bool
    {
        return self::role() === 'admin';
    }

    public static function estPatient(): bool
    {
        return self::role() === 'patient';
    }

    // Numéro de la fiche du patient connecté, toujours lu dans la session (jamais dans l'adresse)
    public static function idPatient(): ?int
    {
        return self::estPatient() ? ($_SESSION['id_patient'] ?? null) : null;
    }

    // Page d'arrivée après la connexion, selon le rôle
    public static function pageAccueil(): string
    {
        return self::estAdmin() ? 'tableau-de-bord.php' : 'mes-rendez-vous.php';
    }

    // Pages réservées à l'admin : un visiteur va vers la connexion, un patient vers l'accueil
    public static function exigerAdmin(): void
    {
        if (!self::estConnecte()) {
            header('Location: login.php');
            exit;
        }
        if (!self::estAdmin()) {
            header('Location: index.php');
            exit;
        }
    }

    // Pages réservées au patient : un visiteur va vers la connexion, un admin vers son tableau de bord
    public static function exigerPatient(): void
    {
        if (!self::estConnecte()) {
            header('Location: login.php');
            exit;
        }
        if (!self::estPatient()) {
            header('Location: tableau-de-bord.php');
            exit;
        }
    }

    // Ancien nom, conservé par sécurité : équivaut à exigerAdmin()
    public static function exigerConnexion(): void
    {
        self::exigerAdmin();
    }

    public static function deconnecter(): void
    {
        self::demarrerSession();

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }

        session_destroy();
    }
}