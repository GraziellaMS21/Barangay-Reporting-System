<?php

namespace App\Support;

class CaseStatus
{
    public const FOR_DOCKETING = 'for_docketing';

    public const FILED = 'filed';

    public const IN_MEDIATION = 'in_mediation';

    public const IN_CONCILIATION = 'in_conciliation';

    public const SETTLED = 'settled';

    public const UNSETTLED = 'unsettled';

    public const ESCALATED = 'escalated';

    public const DISMISSED = 'dismissed';

    public const WITHDRAWN = 'withdrawn';

    public const REFERRED = 'referred';

    public const NOT_PROCEEDING = 'not_proceeding';

    /**
     * @return array<int, string>
     */
    public static function all(): array
    {
        return [
            self::FOR_DOCKETING,
            self::FILED,
            self::IN_MEDIATION,
            self::IN_CONCILIATION,
            self::SETTLED,
            self::UNSETTLED,
            self::ESCALATED,
            self::DISMISSED,
            self::WITHDRAWN,
            self::REFERRED,
            self::NOT_PROCEEDING,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::FOR_DOCKETING => 'For Docketing',
            self::FILED => 'Filed',
            self::IN_MEDIATION => 'In Mediation',
            self::IN_CONCILIATION => 'In Conciliation',
            self::SETTLED => 'Settled',
            self::UNSETTLED => 'Unsettled',
            self::ESCALATED => 'Escalated',
            self::DISMISSED => 'Dismissed',
            self::WITHDRAWN => 'Withdrawn',
            self::REFERRED => 'Referred',
            self::NOT_PROCEEDING => 'Not Proceeding',
        ];
    }

    public static function label(string $status): string
    {
        return self::labels()[$status] ?? ucfirst(str_replace('_', ' ', $status));
    }
}
