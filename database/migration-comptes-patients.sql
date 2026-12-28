SET
    NAMES utf8mb4;

USE clinique_rdv;

ALTER TABLE utilisateur
ADD COLUMN utilisateur_role VARCHAR(20) NOT NULL DEFAULT 'admin' AFTER utilisateur_mot_de_passe,
ADD COLUMN id_patient INT NULL AFTER utilisateur_role,
ADD UNIQUE (id_patient),
ADD CONSTRAINT fk_utilisateur_patient FOREIGN KEY (id_patient) REFERENCES patient (id_patient),
ADD CONSTRAINT ck_utilisateur_role CHECK (utilisateur_role IN ('admin', 'patient')),
ADD CONSTRAINT ck_utilisateur_lien CHECK (
    (
        utilisateur_role = 'patient'
        AND id_patient IS NOT NULL
    )
    OR (
        utilisateur_role = 'admin'
        AND id_patient IS NULL
    )
);

ALTER TABLE utilisateur
ALTER utilisateur_role
DROP DEFAULT;