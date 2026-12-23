<?php

namespace App\Services\Notifications;

/**
 * Traduce al servirlo el texto de notificaciones guardadas en inglés antes de que existiera su
 * traducción. Las nuevas ya se guardan traducidas; aquí solo se reconocen las plantillas conocidas.
 */
class NotificationText
{
    /** Avisos antiguos que ya no se generan y no aportan nada en la bandeja (el registro de seguridad los conserva). */
    private const HIDDEN_MESSAGES = ['Login succeeded'];

    /**
     * Excluye de la bandeja los avisos ocultos.
     *
     * @template TQuery of \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Eloquent\Relations\Relation
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public static function visible($query)
    {
        foreach (self::HIDDEN_MESSAGES as $message) {
            $query->where('data', 'not like', '%'.substr(json_encode(['message' => $message]), 1, -1).'%');
        }

        return $query;
    }

    /** Plantillas con parámetros que se guardaron en inglés. */
    private const TEMPLATES = [
        'Opportunity :code is outside the first-response SLA.',
        'Opportunity :code remains unanswered after its SLA warning.',
        'SLA breached for service ticket :number.',
        'New HR task: :title',
        ':name completed HR task: :title',
        'New leave request from :name.',
        'New work order assigned: :number · :title',
        'Work order updated: :number · :title',
    ];

    /** Mensajes en plural (trans_choice) del resumen diario de acciones. */
    private const CHOICES = [
        '{1} :count operational action requires attention|[2,*] :count operational actions require attention',
        '{1} :count customer invoice is due or overdue|[2,*] :count customer invoices are due or overdue',
        '{1} :count supplier payment is due or overdue|[2,*] :count supplier payments are due or overdue',
        '{1} :count bank movement is pending reconciliation|[2,*] :count bank movements are pending reconciliation',
        '{1} :count financial alert requires attention|[2,*] :count financial alerts require attention',
        '{1} :count action requires attention|[2,*] :count actions require attention',
    ];

    public static function localize(string $message): string
    {
        $translated = __($message);
        if ($translated !== $message) {
            return $translated;
        }

        if (preg_match('/^Your leave request has been (approved|rejected)\.$/', $message, $match)) {
            return $match[1] === 'approved' ? __('Your leave request has been approved.') : __('Your leave request has been rejected.');
        }

        foreach (self::TEMPLATES as $template) {
            if (($params = self::match($template, $message)) !== null) {
                return __($template, $params);
            }
        }

        foreach (self::CHOICES as $choice) {
            foreach (explode('|', $choice) as $form) {
                $form = preg_replace('/^\{1\} |^\[2,\*\] /', '', $form);
                if (($params = self::match($form, $message)) !== null && is_numeric($params['count'] ?? null)) {
                    return trans_choice($choice, (int) $params['count'], $params);
                }
            }
        }

        return $message;
    }

    /** @return array<string, string>|null */
    private static function match(string $template, string $message): ?array
    {
        preg_match_all('/:([a-z_]+)/', $template, $names);
        $pattern = '/^'.preg_replace('/\\\\:[a-z_]+/', '(.+?)', preg_quote($template, '/')).'$/u';
        if (! preg_match($pattern, $message, $values)) {
            return null;
        }

        return array_combine($names[1], array_slice($values, 1));
    }
}
