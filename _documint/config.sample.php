<?php

/*
For browser generation, copy this file to config.php, then change the
generation ID and password. CLI generation does not require config.php.
Web generation is disabled while the password is still 'password'.
Do not commit config.php or include it in published files.
*/
define('DOCUMINT_AUTH_ID', 'admin');
define('DOCUMINT_AUTH_PASSWORD', 'password');

/*
PlantUML server that renders the diagrams. Specify the part of the URL before '/svg/'.
The viewer's browser sends the diagram source to this server.
- Not defined: use the public server, https://www.plantuml.com/plantuml
- Empty string: send nothing and show the diagram source instead
*/
// define('DOCUMINT_PLANTUML_SERVER_URL', 'https://plantuml.example.com');
