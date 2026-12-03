<?php

namespace App\Finance;

/**
 * Computed state of an occurrence (never stored).
 */
enum OccurrenceStatus: string
{
    case Paid = 'paid';
    case Skipped = 'skipped';
    case Pending = 'pending';
    case Overdue = 'overdue';

    /**
     * Label for the user. An overdue income is "Sin confirmar".
     */
    public function label(PaymentKind $kind): string
    {
        return match ($this) {
            self::Paid => $kind === PaymentKind::Income ? 'Recibido' : 'Pagado',
            self::Skipped => 'Omitido',
            self::Pending => $kind === PaymentKind::Income ? 'Esperado' : 'Por pagar',
            self::Overdue => $kind === PaymentKind::Income ? 'Sin confirmar' : 'Vencido',
        };
    }
}
