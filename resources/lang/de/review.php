<?php

declare(strict_types=1);

return [
    'title' => 'Datenschutzsperren prüfen',
    'guidance' => 'Prüfen Sie die Kennungen anhand unabhängiger Nachweise zur Zuordnung und zum Fall, bevor Sie eine Entscheidung erfassen. Entscheidungen führen weder Verknüpfung noch Bereitstellung oder Löschung durch. Ungeklärte Kandidaten und andere Anfragen bleiben durch ihre bestehenden Sperren geschützt.',
    'empty' => 'Für diese Anfrage stehen im Rahmen Ihrer Berechtigungen keine Prüfkandidaten zur Verfügung.',
    'candidate' => 'Prüfkandidat',
    'decision' => 'Verifiziertes Ergebnis',
    'decision_help' => '„Ohne Bezug“ und „Gelöscht“ sind dauerhafte Entscheidungen. „Behalten“ hebt die Sperre für „Löschen“ nur auf, wenn der Beitragende dies unterstützt. Die Bereitstellung gilt nur für diese aktive Auskunfts-/Exportanfrage. Eine Verknüpfung erfordert den bestehenden Workflow zur Verifizierung der Zuordnung.',
    'unrelated' => 'Unabhängig als ohne Bezug zur betroffenen Person verifiziert',
    'erased' => 'Ergänzende Löschung unabhängig verifiziert',
    'retain' => 'Diesen Kandidaten auf Grundlage des erfassten Falls behalten',
    'delivered' => 'Ergänzende Bereitstellung für diese Anfrage abgeschlossen',
    'case_reference' => 'Eingeschränkte Fallreferenz',
    'case_help' => 'Verwenden Sie ein Fallreferenz-Token mit bis zu 500 Buchstaben, Zahlen, Punkten, Unterstrichen, Doppelpunkten, Schrägstrichen, Rautenzeichen oder Bindestrichen. Bewahren Sie personenbezogene Nachweise in der eingeschränkten Fallakte auf.',
    'confirmed' => 'Ich habe das Ergebnis und die zugehörigen Fallnachweise für diese betroffene Person und diese Anfrage verifiziert.',
    'saved' => 'Prüfnachweis erfasst. Wiederholen Sie die Bearbeitung, sobald alle Sperren für diesen Vorgang aufgehoben sind.',
    'invalid' => 'Die Entscheidung kann nicht erfasst werden. Prüfen Sie die aktive Anfrage, das unterstützte Ergebnis und die Fallreferenz. Laden Sie die Seite neu, falls bereits ein anderer Bearbeiter einen Nachweis erfasst hat.',
    'blocked' => 'Blockierte Vorgänge für diese Anfrage',
    'clear' => 'Keine',
    'audit' => 'Auflösungsprotokoll',
    'audit_entry' => ':resolution · :operator · :via · :case · :at',
    'delivery_audit' => 'Bereitstellung #:id · :request · :operator · :case · :at · verbraucht: :consumed',
    'deliveries' => 'Bereitstellungsprotokoll für diese Anfrage',
    'unresolved' => 'Ungeklärt',
    'reasons' => [
        'email_match' => [
            'label' => 'Nur über die E-Mail-Adresse zugeordnet',
            'hint' => 'Dieser Datensatz hat dieselbe E-Mail-Adresse wie die betroffene Person, ist aber nicht mit ihr verknüpft und daher für Export und Löschung gesperrt. Klären Sie anhand unabhängiger Nachweise, wem er gehört, und erfassen Sie ihn dann als ohne Bezug oder verknüpfen Sie ihn über die Verifizierung der Zuordnung.',
        ],
        'foreign_descendant' => [
            'label' => 'Mit Daten einer anderen Person verknüpft',
            'hint' => 'Das Löschen oder Exportieren dieses Datensatzes würde auch Daten einer anderen Person betreffen und ist daher gesperrt. Prüfen Sie, was gemeinsam genutzt wird, und erfassen Sie dann eine Entscheidung zum Behalten mit ihrer Fallgrundlage oder führen Sie eine separate Löschung durch und erfassen Sie sie als gelöscht.',
        ],
        'external_copy' => [
            'label' => 'Kopie in einem anderen System gespeichert',
            'hint' => 'Eine Kopie dieser Daten wird außerhalb von Capell gespeichert, etwa bei einem E-Mail-Anbieter, daher ist die Löschung erst abgeschlossen, wenn dieses System sie bestätigt. Prüfen Sie die Löschung in diesem System und erfassen Sie sie dann als gelöscht.',
        ],
        'unscoped' => [
            'label' => 'Beitragendes Paket kann betroffene Datensätze nicht benennen',
            'hint' => 'Dieses Paket meldet, dass es Daten zur betroffenen Person speichert, kann die Datensätze aber nicht benennen. Daher sind alle Vorgänge gesperrt. Prüfen Sie die Daten des Pakets direkt und erfassen Sie sie dann als ohne Bezug oder gelöscht.',
        ],
        'unknown' => [
            'label' => 'Prüfung erforderlich',
            'hint' => 'Das beitragende Paket hat einen Grund angegeben, den diese Ansicht nicht kennt, daher bleibt der Datensatz gesperrt. Fragen Sie die Person, die das Paket verwaltet, was er bedeutet, bevor Sie eine Entscheidung erfassen.',
        ],
    ],
];
