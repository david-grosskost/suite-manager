<?php

/*
 * « Installer en local »: a client's production, or a demo, on one's computer.
 */
return [
    'button' => 'Installer en local',
    'title_client' => 'Installer :name en local',
    'title_demo' => 'Installer la démo de :name en local',
    'intro_client' => 'Une copie de la prod, avec les vraies données du client, sur votre PC : pour comprendre un problème et le corriger avant le staging. Le code local est celui de la version en prod.',
    'intro_demo' => 'Une copie de la démo, avec ce que le prospect a saisi, sur votre PC : pour comprendre un problème et le corriger. Elle remplace les données de votre instance locale du core.',
    'prerequisites' => 'Prérequis, une fois pour toutes',
    'requirements' => [
        'docker' => ['label' => 'Docker Desktop', 'help' => 'Lancé avant la commande.'],
        'git' => ['label' => 'Git, avec Git Bash', 'help' => 'La commande se colle dans Git Bash.'],
        'make' => ['label' => 'make', 'help' => 'Dans Git Bash : make --version doit répondre.'],
        'proxy' => ['label' => 'Le reverse-proxy local', 'help' => 'Le dépôt reverse-proxy (Traefik), qui sert les adresses en .dev.localhost. La première fois, lancez make app@install dans son dossier.'],
        'gh' => ['label' => 'GitHub CLI (gh), connecté', 'help' => 'winget install --id GitHub.cli, rouvrir Git Bash, puis gh auth login --web.'],
        'access' => ['label' => 'L’accès au dépôt :repository', 'help' => 'Avec le compte GitHub de gh. Sans accès, la commande le dit et s’arrête.'],
    ],
    'command' => 'Commande à coller dans Git Bash',
    'command_help' => 'Elle clone le dépôt dans le dossier « projects » de votre dossier personnel (créé s’il manque) s’il n’y est pas, se place sur la bonne version, installe l’instance, puis demande la copie à GitHub et l’installe (quelques minutes).',
    'projects_dir' => 'Pour un autre dossier, ajoutez export SUITECRM_PROJECTS=/f/projects (avec votre chemin) dans ~/.bashrc, puis rouvrez Git Bash.',
    'version' => 'Version de la prod : :version.',
    'version_unknown' => 'Version de la prod inconnue : le code local sera celui de main.',
    'copy' => 'Copier',
    'copied' => 'Copié',
    'reminder' => 'À retenir',
    'reminder_client' => 'Les données réelles du client restent sur ce PC jusqu’à :command. Lancez-la dès que le problème est compris.',
    'reminder_demo' => 'La copie de la démo reste sur ce PC jusqu’à :command.',
    'traced' => 'Chaque copie est tracée dans GitHub (Actions : qui, quand). Ne copiez pas ces données ailleurs.',
    'unavailable' => 'La commande ne peut pas être préparée pour ce dépôt. Prévenez un administrateur.',
    'close' => 'Fermer',
];
