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

        ini_set('session.use_strict_mode', '1');   // refuse un identifiant de session inventé
        ini_set('session.use_only_cookies', '1');  // jamais d'identifiant dans l'adresse
        ini_set('session.gc_maxlifetime', (string) self::INACTIVITE);
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,   // cookie illisible par JavaScript
            'samesite' => 'Lax',  // cookie non envoyé depuis un autre site
            'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        ]);
        session_start();

        // Session inactive trop longtemps : on la vide et on change son identifiant
        if (isset($_SESSION['derniere_activite']) && time() - $_SESSION['derniere_activite'] > self::INACTIVITE) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
        $_SESSION['derniere_activite'] = time();

        // Pages de l'admin : le navigateur ne les garde pas en cache
        // (le bouton Retour ne les réaffiche pas après une déconnexion)
        if (isset($_SESSION['id_utilisateur']) && !headers_sent()) {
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

        $pdo = Database::getConnection();

        $stmt = $pdo->prepare(
            'SELECT id_utilisateur, utilisateur_login, utilisateur_mot_de_passe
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

        return true;
    }

    public static function estConnecte(): bool
    {
        self::demarrerSession();
        return isset($_SESSION['id_utilisateur']);
    }

    public static function exigerConnexion(): void
    {
        if (!self::estConnecte()) {
            header('Location: login.php');
            exit;
        }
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