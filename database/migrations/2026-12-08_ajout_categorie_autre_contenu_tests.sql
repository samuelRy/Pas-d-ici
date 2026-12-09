-- Catégorie temporaire pour permettre aux testeurs de publier du contenu
-- qui ne correspond pas aux quatre danses du corpus de test.
-- À exécuter une seule fois sur une base déjà installée.

INSERT IGNORE INTO danses (nom, region_origine)
VALUES ('Autre contenu', 'Catégorie temporaire destinée aux tests des publications hors corpus');
