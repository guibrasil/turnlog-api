<?php

declare(strict_types=1);

/*
 * What suits each moment. These lists are a matter of taste, so change them freely.
 * The names are those of Discogs, which has both "Bossa Nova" (Jazz) and "Bossanova"
 * (Latin). A record matches when it has any of the styles.
 */

return [

    // A genre counts only for a record without styles, because it is too broad.
    'mood' => [
        'relax' => [
            'styles' => [
                'Ambient', 'Downtempo', 'New Age', 'Bossa Nova', 'Bossanova', 'Cool Jazz', 'Smooth Jazz',
                'Easy Listening', 'Lounge', 'Folk', 'Acoustic', 'Ballad', 'Soft Rock', 'Chanson',
                'Modern Classical', 'Impressionist', 'Trip Hop', 'Neo Soul',
            ],
            'genres' => ['Jazz', 'Classical'],
        ],
        'focus' => [
            'styles' => [
                'Ambient', 'Modern Classical', 'Minimal', 'Baroque', 'Classical', 'Impressionist',
                'Post Rock', 'Berlin-School', 'Downtempo', 'Modal', 'Cool Jazz', 'New Age',
            ],
            'genres' => ['Classical'],
        ],
        'dance' => [
            'styles' => [
                'Disco', 'Boogie', 'Funk', 'Jazz-Funk', 'House', 'Techno', 'Synth-pop', 'Dance-pop',
                'Afrobeat', 'Salsa', 'Samba', 'Calypso', 'Ska', 'Drum n Bass',
            ],
            'genres' => ['Funk / Soul', 'Latin'],
        ],
        'dinner' => [
            'styles' => [
                'Bossa Nova', 'Bossanova', 'Cool Jazz', 'Soul-Jazz', 'Smooth Jazz', 'Latin Jazz',
                'Easy Listening', 'Lounge', 'Vocal', 'Soul', 'Neo Soul', 'MPB', 'Chanson', 'Soft Rock',
                'Swing',
            ],
            'genres' => ['Jazz'],
        ],
    ],

    'weather' => [
        'clear' => [
            'Surf', 'Reggae', 'Roots Reggae', 'Ska', 'Calypso', 'Samba', 'Bossa Nova', 'Bossanova',
            'Disco', 'Funk', 'Soul', 'Indie Pop', 'Power Pop', 'Country Rock',
        ],
        'cloudy' => [
            'Folk', 'Folk Rock', 'Indie Rock', 'Soft Rock', 'Trip Hop', 'Downtempo', 'Shoegaze',
        ],
        'rain' => [
            'Ambient', 'Downtempo', 'Trip Hop', 'Cool Jazz', 'Modern Classical', 'Folk', 'Acoustic',
            'Ballad', 'Shoegaze', 'Ethereal',
        ],
        'storm' => [
            'Prog Rock', 'Psychedelic Rock', 'Post Rock', 'Krautrock', 'Hard Rock', 'Heavy Metal',
            'Darkwave', 'Romantic', 'Delta Blues',
        ],
        'snow' => [
            'Ambient', 'Modern Classical', 'Classical', 'Baroque', 'Romantic', 'Folk', 'Ethereal',
            'Cool Jazz', 'Vocal',
        ],
    ],

    'time_of_day' => [
        'morning' => [
            'Folk', 'Acoustic', 'Bossa Nova', 'Bossanova', 'Baroque', 'Classical', 'Soft Rock',
            'Indie Pop', 'Soul',
        ],
        'afternoon' => [
            'Pop Rock', 'Power Pop', 'Indie Rock', 'Country Rock', 'Surf', 'Reggae', 'Funk', 'Soul-Jazz',
            'MPB',
        ],
        'evening' => [
            'Cool Jazz', 'Hard Bop', 'Soul-Jazz', 'Bossa Nova', 'Bossanova', 'Vocal', 'Lounge', 'Soul',
            'Neo Soul', 'Contemporary R&B', 'Ambient', 'Downtempo',
        ],
        'night' => [
            'Ambient', 'Downtempo', 'Trip Hop', 'Dub', 'House', 'Minimal', 'Darkwave', 'Ethereal',
            'Modal',
        ],
    ],

    'season' => [
        'spring' => [
            'Folk', 'Indie Pop', 'Bossa Nova', 'Bossanova', 'MPB', 'Impressionist', 'Soft Rock',
        ],
        'summer' => [
            'Reggae', 'Surf', 'Disco', 'Boogie', 'Samba', 'Salsa', 'Ska', 'Calypso', 'Afrobeat',
        ],
        'autumn' => [
            'Folk Rock', 'Cool Jazz', 'Soul', 'Acoustic', 'Shoegaze', 'Trip Hop', 'Country Blues',
        ],
        'winter' => [
            'Ambient', 'Modern Classical', 'Romantic', 'Baroque', 'Post Rock', 'Vocal', 'Chanson',
        ],
    ],

    // The other days suit nothing in particular.
    'day_of_week' => [
        'friday' => [
            'Disco', 'Boogie', 'Funk', 'House', 'Techno', 'Salsa', 'Hard Rock', 'Punk',
        ],
        'saturday' => [
            'Disco', 'Boogie', 'Funk', 'House', 'Techno', 'Salsa', 'Hard Rock', 'Punk',
        ],
        'sunday' => [
            'Gospel', 'Soul', 'Cool Jazz', 'Folk', 'Acoustic', 'Classical', 'Bossa Nova', 'Bossanova',
            'Reggae',
        ],
    ],

];
