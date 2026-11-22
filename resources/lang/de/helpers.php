<?php

declare(strict_types=1);

return [
    'ConsentPolicyResource' => [
        'site_id' => 'Geben Sie eine Website-Nummer ein oder lassen Sie das Feld leer, wenn der Datensatz keiner Website zugeordnet sein soll.',
        'metadata' => 'Speichern Sie zusätzliche Angaben als benannte Werte für diesen Datensatz.',
        'key' => 'Verwenden Sie eine stabile Referenz, um die Richtlinie über ihre Versionen hinweg zu identifizieren.',
        'version' => 'Geben Sie die Versionsreferenz ein, die zusammen mit der Einwilligung für diese Richtlinie erfasst wird.',
        'type' => 'Wählen Sie die Kategorie der Richtlinie, die erfasst wird.',
        'content_hash' => 'Erfassen Sie den Inhalts-Fingerabdruck, mit dem diese Version der Richtlinie identifiziert wird.',
        'effective_at' => 'Erfassen Sie, wann diese Richtlinienversion in Kraft tritt.',
        'published_at' => 'Erfassen Sie, wann diese Richtlinienversion veröffentlicht wurde.',
        'retired_at' => 'Erfassen Sie, wann diese Richtlinienversion außer Kraft gesetzt wurde.',
    ],
    'ConsentRecordResource' => [
        'site_id' => 'Prüfen Sie die Website-Nummer, die diesem Einwilligungsdatensatz zugeordnet ist.',
        'subject_type' => 'Prüfen Sie, auf welche Art von Person oder Datensatz sich diese Einwilligung bezieht.',
        'subject_id' => 'Prüfen Sie die Referenz der Person oder des Datensatzes, auf die bzw. den sich diese Einwilligung bezieht.',
        'policy_version' => 'Prüfen Sie die Richtlinienversion, die bei dieser Entscheidung erfasst wurde.',
        'category' => 'Prüfen Sie, welche Einwilligungskategorie diese Entscheidung abdeckt.',
        'decision' => 'Prüfen Sie, ob die Einwilligung erteilt oder verweigert wurde.',
        'jurisdiction' => 'Prüfen Sie den Rechtsraum, der bei dieser Einwilligung erfasst wurde.',
        'metadata' => 'Prüfen Sie die zusätzlichen Angaben, die zu diesem Einwilligungsdatensatz gespeichert sind.',
    ],
    'PolicyAcceptanceResource' => [
        'site_id' => 'Prüfen Sie die Website-Nummer, die dieser Zustimmung zugeordnet ist.',
        'subject_type' => 'Prüfen Sie, welche Art von Person oder Datensatz die Richtlinie akzeptiert hat.',
        'subject_id' => 'Prüfen Sie die Referenz der Person oder des Datensatzes, die bzw. der die Richtlinie akzeptiert hat.',
        'policy_type' => 'Prüfen Sie die Kategorie der Richtlinie, die akzeptiert wurde.',
        'policy_key' => 'Prüfen Sie die Referenz der Richtlinie, die akzeptiert wurde.',
        'policy_version' => 'Prüfen Sie die Version der Richtlinie, die akzeptiert wurde.',
        'context' => 'Prüfen Sie den Kontext, der bei der Akzeptanz der Richtlinie erfasst wurde.',
        'metadata' => 'Prüfen Sie die zusätzlichen Angaben, die zu dieser Zustimmung gespeichert sind.',
    ],
    'RetentionRuleResource' => [
        'site_id' => 'Geben Sie eine Website-Nummer ein oder lassen Sie das Feld leer, wenn der Datensatz keiner Website zugeordnet sein soll.',
        'metadata' => 'Speichern Sie zusätzliche Angaben als benannte Werte für diesen Datensatz.',
        'data_domain' => 'Benennen Sie die Datenkategorie für Referenz- und Aufbewahrungsprüfungsdatensätze; dadurch wird nicht gefiltert, welche Datensätze ausgewählt werden.',
        'record_type' => 'Wählen Sie die Art der gespeicherten Datensätze, die diese Regel verarbeitet.',
        'retention_days' => 'Verarbeiten Sie Datensätze, die diese Anzahl an Tagen oder älter sind, anhand ihres Einwilligungs-, Zustimmungs-, Übermittlungs- oder Erstellungsdatums.',
        'action' => 'Wählen Sie, ob passende Datensätze gelöscht, anonymisiert oder zur Prüfung markiert werden.',
        'legal_basis' => 'Erfassen Sie den Grund für die Aufbewahrung dieser Daten über den gewählten Zeitraum.',
        'is_active' => 'Berücksichtigen Sie diese Regel, wenn der Aufbewahrungsprozess ausgeführt wird.',
    ],
    'PrivacyRequestResource' => [
        'requester_email' => 'Antworten Sie an diese Adresse zur Anfrage und senden Sie einen Download-Link an sie. Sie wird verschlüsselt gespeichert und automatisch entfernt, sobald die Anfrage für den konfigurierten Zeitraum abgeschlossen ist.',
        'linked_account' => 'Es werden nur Konten aufgelistet, deren E-Mail-Adresse mit der Adresse der anfragenden Person übereinstimmt.',
        'email_hash' => 'Prüfen Sie den Fingerabdruck, mit dem die E-Mail-Adresse der anfragenden Person abgeglichen wird, ohne sie hier im Klartext zu speichern.',
        'due_at' => 'Legen Sie die Frist fest, anhand derer überfällige Anfragen erkannt werden.',
        'due_at_verifying' => 'Die Frist beginnt, sobald die anfragende Person die Anfrage bestätigt. Daher gibt es noch nichts festzulegen.',
        'verification_method' => 'Wählen Sie, wie Sie bestätigt haben, dass die anfragende Person die betroffene Person ist oder in deren Auftrag handelt.',
        'verification_evidence' => 'Beschreiben Sie die von Ihnen durchgeführte Prüfung, damit die Entscheidung später nachvollzogen werden kann. Fügen Sie keine Kopien von Ausweisdokumenten ein.',
        'workflow_payload' => 'Speichern Sie Details zur Bearbeitung der Anfrage; vorhandene Export- und manuelle Prüfdetails werden ebenfalls hier aufbewahrt.',
        'metadata' => 'Speichern Sie zusätzliche Angaben als benannte Werte für diese Anfrage.',
        'reason' => 'Erfassen Sie, warum die Anfrage abgelehnt wird.',
    ],
];
