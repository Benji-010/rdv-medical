<?php
// Limite les tentatives de connexion par adresse IP :
// 5 échecs en 15 minutes bloquent la connexion pendant 10 minutes.
class LimiteConnexion
{
    private const MAX_ECHECS = 5;
    private const FENETRE    = 900;   // secondes
    private const BLOCAGE    = 120;   // secondes

    // Un petit fichier par adresse IP, dans le dossier temporaire du système (hors du projet)
    private static function fichier(): string
    {
        $dossier = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'clinique-connexion';
        if (!is_dir($dossier)) {
            mkdir($dossier, 0700, true);
        }
        // REMOTE_ADDR seulement : les en-têtes comme X-Forwarded-For peuvent être falsifiés
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'inconnue';
        return $dossier . DIRECTORY_SEPARATOR . hash('sha256', $ip) . '.json';
    }

    // Lit l'état, le modifie avec $action, le réécrit, le tout sous verrou
    private static function modifier(callable $action)
    {
        $f = fopen(self::fichier(), 'c+');
        if ($f === false) {
            return null;
        }

        flock($f, LOCK_EX);
        $etat = json_decode(stream_get_contents($f) ?: '', true);
        if (!is_array($etat)) {
            $etat = ['echecs' => [], 'bloque_jusqua' => 0];
        }

        $resultat = $action($etat);

        ftruncate($f, 0);
        rewind($f);
        fwrite($f, json_encode($etat));
        fflush($f);
        flock($f, LOCK_UN);
        fclose($f);

        return $resultat;
    }

    // Secondes restantes avant la fin du blocage (0 si l'adresse n'est pas bloquée)
    public static function secondesRestantes(): int
    {
        return (int) self::modifier(fn(array &$etat) => max(0, $etat['bloque_jusqua'] - time()));
    }

    public static function enregistrerEchec(): void
    {
        self::modifier(function (array &$etat) {
            $maintenant = time();

            // On ne garde que les échecs récents
            $etat['echecs'] = array_values(array_filter(
                $etat['echecs'],
                fn($t) => $t > $maintenant - self::FENETRE
            ));
            $etat['echecs'][] = $maintenant;

            if (count($etat['echecs']) >= self::MAX_ECHECS) {
                $etat['bloque_jusqua'] = $maintenant + self::BLOCAGE;
                $etat['echecs'] = [];
            }
        });
    }

    // Après une connexion réussie
    public static function reinitialiser(): void
    {
        @unlink(self::fichier());
    }
}