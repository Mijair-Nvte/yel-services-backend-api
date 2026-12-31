<?php

/*
| Filtro de palabras ofensivas de la Comunidad (regla 1.2 de Apple).
|
| `default_words` siempre está activa para todas las empresas. Cada empresa agrega
| las suyas desde el dashboard (tabla community_banned_words).
| Se comparan sin acentos, sin mayúsculas y sin letras repetidas, y también
| en plural: "pendejo" bloquea "PENDEJOS", "pendeeejo" y "p3ndejo".
| Usa palabras completas: "puta" no bloquea "computadora".
*/

return [

    'default_words' => [
        // Español
        'pendejo', 'pendeja', 'puta', 'puto', 'putita', 'hijo de puta', 'hija de puta', 'hdp', 'ptm',
        'cabron', 'cabrona', 'chinga', 'chingada', 'chingado', 'chingar', 'chingate', 'chingadera',
        'verga', 'culero', 'culera', 'mamon', 'mamona', 'joto', 'maricon', 'marica',
        'mierda', 'gilipollas', 'malparido', 'malparida', 'pelotudo', 'pelotuda', 'culiao',
        'concha de tu madre', 'chupapija', 'mamaguevo', 'mamahuevo', 'pajero',
        'sudaca', 'retrasado mental',
        // Inglés
        'fuck', 'fucking', 'fucker', 'motherfucker', 'shit', 'bullshit', 'bitch', 'asshole', 'cunt',
        'dick', 'pussy', 'whore', 'slut', 'bastard', 'nigger', 'nigga', 'faggot', 'fag', 'retard',
    ],

    'message' => 'Tu mensaje tiene palabras que no están permitidas en la Comunidad. Edítalo e intenta de nuevo.',

];
