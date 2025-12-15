@echo off
cd /d "%~dp0"
php artisan militaire:create-chef-poste --matricule=CHF000 --password="Azerty2025@" --nom="Chef" --prenom="de Poste" --grade="Capitaine" --poste-chef="Poste Principal" --email="chf000@armee.sn" --statut-compte="actif"
pause

