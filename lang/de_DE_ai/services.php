<?php

return [

    'mdt' => [
        'io' => [
            'export_string' => [
                'category' => [
                    'pull'         => 'Zug %d',
                    'raid_markers' => 'Schlachtzugsmarkierungen',
                ],
                'unable_to_find_mdt_enemy_for_kg_enemy'             => 'MDT-Äquivalent für Keystone.guru-Feind mit NPC %s (enemy_id: %d, npc_id: %d) konnte nicht gefunden werden.',
                'unable_to_find_mdt_enemy_for_kg_enemy_details'     => 'Dies zeigt an, dass deine Route einen Feind tötet, dessen NPC MDT bekannt ist, aber Keystone.guru hat diesen Feind noch nicht mit einem MDT-Äquivalent gekoppelt (oder er existiert nicht in MDT).',
                'unable_to_find_mdt_enemy_for_kg_caused_empty_pull' => 'Dieser Zug wurde entfernt, da alle ausgewählten Feinde in MDT nicht gefunden werden konnten, was zu einem ansonsten leeren Zug führte.',
                'unable_to_find_mdt_enemy_for_kg_raid_marker'       => 'Für den Gegner mit der Schlachtzugsmarkierung %s konnte kein MDT-Äquivalent gefunden werden (npc_id: %s).',
                'unable_to_place_kill_zone_spells_note'             => 'Die diesem Pull zugewiesenen Zauber wurden nicht exportiert: Sie werden als MDT-Notiz neben dem Pull exportiert, aber dieser Pull hat weder Gegner noch einen Bereich, an dem diese Notiz platziert werden könnte.',
            ],
            'import_string' => [
                'category' => [
                    'awakened_obelisks' => 'Erweckte Obelisken',
                    'pulls'             => 'Züge',
                    'notes'             => 'Notizen',
                    'arrows'            => 'Pfeile',
                    'lines'             => 'Linien',
                    'brushlines'        => 'Linien',
                    'paths'             => 'Wege',
                    'pull'              => 'Zug %d',
                    'object'            => 'Objekt %d',
                    'raid_markers'      => 'Schlachtzugsmarkierungen',
                    'mdt_string'        => 'MDT-String',
                ],
                'mdt_string_pasted_twice'                              => 'Dieser MDT-String sieht aus, als wäre er zweimal eingefügt worden. Nur die erste Route darin wird importiert.',
                'mdt_string_pasted_twice_details'                      => 'Wenn das nicht die gewünschte Route ist, leere das Feld und füge den String aus MDT nur einmal ein.',
                'object_out_of_bounds'                                 => 'Kommentar konnte nicht platziert werden: Kommentar ":comment" konnte nicht platziert werden, da das Objekt außerhalb der Grenzen liegt.',
                'line_out_of_bounds'                                   => 'Linie konnte nicht platziert werden: Alle ihre Punkte liegen außerhalb der Grenzen.',
                'arrow_out_of_bounds'                                  => 'Pfeil konnte nicht platziert werden: Alle seine Punkte liegen außerhalb der Grenzen.',
                'line_too_long'                                        => 'Eine Linie konnte nicht importiert werden: Sie hat mehr Punkte, als Keystone.guru für eine Linie speichern kann.',
                'limit_reached_pulls'                                  => 'Route konnte nicht importiert werden: mehr als das Maximum von :limit Zügen.',
                'limit_reached_brushlines'                             => 'Route konnte nicht importiert werden: mehr als das Maximum von :limit Linien.',
                'limit_reached_paths'                                  => 'Route konnte nicht importiert werden: mehr als das Maximum von :limit Pfaden.',
                'limit_reached_arrows'                                 => 'Route kann nicht importiert werden: mehr als das Maximum von :limit Pfeilen.',
                'limit_reached_notes'                                  => 'Route konnte nicht importiert werden: mehr als das Maximum von :limit Notizen.',
                'unable_to_find_floor_for_object'                      => 'Keystone.guru Stockwerk, das dem MDT Stockwerk-ID %d entspricht, konnte nicht gefunden werden.',
                'unable_to_find_floor_for_object_details'              => 'Dies weist darauf hin, dass MDT ein Stockwerk hat, das Keystone.guru nicht hat.',
                'unable_to_find_mdt_enemy_for_clone_index'             => 'MDT-Gegner für Klon-Index %s und NPC-Index %s konnte nicht gefunden werden.',
                'unable_to_find_mdt_enemy_for_clone_index_details'     => 'Dies weist darauf hin, dass MDT einen Gegner zugeordnet hat, der in Keystone.guru noch nicht bekannt ist.',
                'unable_to_find_kg_equivalent_for_mdt_enemy'           => 'Keystone.guru-Äquivalent für MDT-Gegner %s mit NPC %s (ID: %s) konnte nicht gefunden werden.',
                'unable_to_find_kg_equivalent_for_mdt_enemy_details'   => 'Dies weist darauf hin, dass deine Route einen Gegner tötet, dessen NPC Keystone.guru bekannt ist, aber Keystone.guru diesen Gegner noch nicht zugeordnet hat.',
                'unable_to_find_awakened_enemy_for_final_boss'         => 'Erweckter Feind %s (%s) beim Endboss in %s konnte nicht gefunden werden.',
                'unable_to_find_awakened_enemy_for_final_boss_details' => 'Dies weist darauf hin, dass Keystone.guru einen Zuordnungsfehler hat, der korrigiert werden muss. Sende die obige Warnung an mich und ich werde sie korrigieren.',
                'unable_to_find_enemies_pull_skipped'                  => 'Das Nichtfinden von Gegnern führte dazu, dass ein Pull übersprungen wurde.',
                'unable_to_find_enemies_pull_skipped_details'          => 'Dies kann darauf hinweisen, dass MDT kürzlich ein Update hatte, das in Keystone.guru noch nicht integriert ist.',
                'unable_to_find_awakened_obelisks'                     => 'Awakened Obelisks für deine Dungeon/Woche-Kombination konnten nicht gefunden werden. Deine Awakened Obelisk-Überspringungen werden nicht importiert.',
                'unable_to_find_awakened_obelisk_different_floor'      => 'Awakened Obelisk :name konnte nicht importiert werden, es befindet sich auf einem anderen Stockwerk als der Obelisk selbst. Keystone.guru unterstützt dies derzeit nicht.',
                'unable_to_find_awakened_obelisk_enemy'                => 'Erwachter Obelisk :name kann nicht importiert werden, sein Gegner konnte für deine Dungeon-/Wochen-Kombination nicht aufgelöst werden.',
                'unable_to_decode_mdt_import_string'                   => 'MDT-Import-String konnte nicht dekodiert werden',
                'unable_to_validate_mdt_import_string'                 => 'MDT-Importzeichenfolge konnte nicht validiert werden',
            ],
        ],
    ],
    'npcservice' => [
        'all_dungeons' => 'Alle Dungeons',
    ],
    'dungeonroute' => [
        'upgrade_draft' => [
            'mdt_import_route_is_draft'     => 'Ein MDT-String kann nicht in einen Entwurf importiert werden. Importiere ihn stattdessen in die Route, zu der dieser Entwurf gehört.',
            'mdt_import_route_is_sandbox'   => 'Ein MDT-String kann nicht in eine temporäre Route importiert werden. Speichere die Route zuerst oder importiere den String als neue Route.',
            'mdt_import_pending_draft'      => 'Diese Route hat bereits einen Entwurf. Verwirf ihn, um den MDT-String zu importieren, oder wende den Entwurf zuerst an bzw. verwirf ihn.',
            'mdt_import_draft_changed'      => 'Der Entwurf dieser Route wurde ersetzt, nachdem du ihn verwerfen wolltest, daher wurde nichts geändert. Lade die Seite neu, um den aktuellen Entwurf zu prüfen, bevor du erneut importierst.',
            'mdt_import_other_dungeon'      => 'Dieser MDT-String ist für :stringDungeon, diese Route aber für :routeDungeon. Importiere stattdessen einen String für :routeDungeon.',
            'mdt_import_string_has_errors'  => 'Dieser MDT-String kann nicht importiert werden: :errors Es wurde nichts geändert.',
            'mdt_import_other_game_version' => 'Dieser MDT-String konnte nicht der Spielversion dieser Route zugeordnet werden, daher wurde nichts geändert.',
            'mdt_import_outdated_mapping'   => 'Dieser MDT-String wurde mit einer veralteten Version von Mythic Dungeon Tools erstellt. Importiere ihn in ein aktuelles Mythic Dungeon Tools, korrigiere die Route dort und exportiere sie erneut.',
        ],
    ],
    'combatlogservice' => [
        'analyze_combat_log' => [
            'verify_error'     => 'Kampflog konnte nicht überprüft werden: :error',
            'processing_error' => 'Kampflog konnte nicht verarbeitet werden: :error',
        ],
    ],
    'combatlog' => [
        'enemy_failure_analysis' => [
            'verdict' => [
                'npc_not_mapped'       => 'NPC nicht gemappt',
                'no_enemy_in_range'    => 'Kein Gegner in Reichweite',
                'enemies_exhausted'    => 'Mehr im Spiel als gemappt',
                'wrong_floor_artifact' => 'Wahrscheinlich durch eine falsche Etage verursacht',
            ],
            'suggestion' => [
                'npc_not_mapped'       => ':npc ist in dieser Mapping-Version überhaupt nicht vorhanden, wurde hier aber :count Mal in :routes Routen angegriffen. Füge ihn (oder sein Pack) an dieser Stelle hinzu.',
                'no_enemy_in_range'    => 'Der nächstgelegene gemappte :npc (Gegner :enemy_id) ist :distance Yards entfernt und liegt damit außerhalb der Kampfreichweite von :range Yards. Wahrscheinlich fehlt hier ein Pack mit :npc, oder es ist an der falschen Stelle gemappt.',
                'enemies_exhausted'    => 'Der NPC :npc ist :enemies-mal in Reichweite gemappt, aber Routen scheitern hier trotzdem etwa :avg Mal pro Route – das Spiel hat in diesem Pack wahrscheinlich mehr davon als das Mapping.',
                'wrong_floor_artifact' => 'Kein :npc ist auf dieser Etage in Reichweite, aber auf einer anderen Etage befindet sich einer innerhalb von :distance Yards. Die aufgezeichnete Etage wird aus dem vorherigen NPC im Log abgeleitet; daher liegt das höchstwahrscheinlich an dieser Ableitung. Prüfe das, bevor du das Mapping änderst.',
            ],
        ],
        'enemy_resolution_analysis' => [
            'verdict' => [
                'displaced' => 'An der falschen Stelle gemappt',
                'converged' => 'Läuft vor dem ersten Log-Eintrag zur Gruppe',
                'scatter'   => 'Verstreut',
            ],
            'subject' => [
                'pack'  => 'Pack :group (ID :pack_id)',
                'enemy' => 'Gegner :enemy_id',
            ],
            'suggestion' => [
                'displaced'               => 'Der Kampf begann :distance Yards von der Stelle entfernt, an der :subject gemappt ist (Routen: :routes, :share% aller Routen), immer in dieselbe Richtung und mit erhaltener Form. Verschiebe :subject an die Stelle, an der der Kampf beginnt.',
                'displaced_shape_unknown' => 'Der Kampf begann :distance Yards von der Stelle entfernt, an der :subject gemappt ist (Routen: :routes, :share% aller Routen), immer in dieselbe Richtung. Zu wenige seiner Gegner wurden zugeordnet, um zu erkennen, ob die Form erhalten blieb oder sich zusammengezogen hat - prüfe das, bevor du :subject an die Stelle verschiebst, an der der Kampf beginnt.',
                'converged'               => 'Der Kampf begann :distance Yards von der Stelle entfernt, an der :subject gemappt ist (Routen: :routes, :share% aller Routen), aber zusammengezogen (Formverhältnis :ratio): Die Bewegung zur Gruppe erfolgt vor dem ersten Log-Eintrag, hier kämpft die Gruppe also. Lass das Mapping, wie es ist.',
                'scatter'                 => 'Der Kampf begann im Schnitt :distance Yards von der Stelle entfernt, an der :subject gemappt ist (Routen: :routes), aber in alle Richtungen (Konsistenz :consistency). Body-Pulls oder Patrouillen - nichts zu verschieben.',
            ],
        ],
    ],

];
