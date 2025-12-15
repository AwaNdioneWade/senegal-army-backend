@echo off
cd /d "%~dp0"
php artisan militaire:create-chef-poste --matricule=CHF000 --nom="Ndiaye" --prenom="Amadou" --grade="Capitaine" --email="chf000@armee.sn" --password="Azerty2025@" --telephone="77127" --poste-affectation="Poste Principal" --poste-chef="Poste Principal" --unite="1ère Compagnie" --date-naissance="1980-05-15" --date-affectation-chef="2025-01-01" --genre="H" --quart-travail="Jour" --statut-compte="actif" --statut="Présent"
pause

