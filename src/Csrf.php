<?php
require_once __DIR__ . '/Auth.php';

class Csrf
{
    // Jeton secret propre à la session, créé au premier appel
    public static function jeton(): string
    {
        Auth::demarrerSession();
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    // Champ caché à mettre dans chaque formulaire POST
    public static function champ(): string
    {
        return '<input type="hidden" name="csrf" value="' . self::jeton() . '">';
    }

    // Compare le jeton reçu à celui de la session (comparaison à temps constant)
    public static function verifier(): bool
    {
        Auth::demarrerSession();
        $recu = $_POST['csrf'] ?? '';
        return is_string($recu) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $recu);
    }
}