SET
    NAMES utf8mb4;

USE clinique_rdv;

-- Durées de consultation autorisées (relançable sans créer de doublons)
INSERT INTO
    tranche_horaire (tranche_libelle, tranche_minutes)
SELECT
    v.libelle,
    v.minutes
FROM
    (
        SELECT
            '1/2 Heure' AS libelle,
            30 AS minutes
        UNION ALL
        SELECT
            '3/4 Heure',
            45
        UNION ALL
        SELECT
            '1 Heure',
            60
        UNION ALL
        SELECT
            '1,5 Heure',
            90
        UNION ALL
        SELECT
            '2 heures',
            120
    ) AS v
WHERE
    NOT EXISTS (
        SELECT
            1
        FROM
            tranche_horaire t
        WHERE
            t.tranche_minutes = v.minutes
    );