<?php
// Règle l'affichage des erreurs selon config/environnement.php.
function initialiserErreurs(): void
{
    $fichier       = __DIR__ . '/../config/environnement.php';
    $reglages      = is_file($fichier) ? require $fichier : [];
    $developpement = ($reglages['mode'] ?? 'production') === 'developpement';

    // Journal hors de public/ : inaccessible depuis le navigateur
    $dossier = __DIR__ . '/../logs';
    if (!is_dir($dossier)) {
        @mkdir($dossier, 0755, true);
    }

    error_reporting(E_ALL);
    ini_set('log_errors', '1');
    ini_set('error_log', $dossier . '/php-errors.log');
    ini_set('display_errors', $developpement ? '1' : '0');

    if ($developpement) {
        return;
    }

    // Production : une erreur fatale affiche une page neutre, le détail va dans le journal
    set_exception_handler(function (Throwable $e) {
        error_log(get_class($e) . ' : ' . $e->getMessage() . ' dans ' . $e->getFile() . ':' . $e->getLine());

        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/html; charset=UTF-8');
        }
        echo '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8">'
           . '<meta name="viewport" content="width=device-width, initial-scale=1">'
           . '<title>Erreur | Clinique Santé Plus</title></head>'
           . '<body style="font-family: sans-serif; max-width: 32rem; margin: 4rem auto; padding: 0 1rem;">'
           . '<h1>Une erreur est survenue</h1>'
           . '<p>Veuillez réessayer dans quelques instants.</p>'
           . '<p><a href="index.php">Retour à l’accueil</a></p></body></html>';
    });
}

initialiserErreurs();