<?php

class PPS_Update_History
{
    public const OPTION_KEY = 'pps_update_run_history';

    public const MAX_RUNS = 40;

    /**
     * @param string               $trigger cron|bulk
     * @param string               $started_at
     * @param string               $finished_at
     * @param array<int, array>    $items
     */
    public static function record_run($trigger, $started_at, $finished_at, array $items)
    {
        $success = 0;
        $failed = 0;

        foreach ($items as $item) {
            if (! empty($item['success'])) {
                $success++;
            } else {
                $failed++;
            }
        }

        $total = count($items);

        $run = array(
            'id'              => function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : uniqid('pps_', true),
            'trigger'         => $trigger,
            'trigger_label'   => self::trigger_label($trigger),
            'started_at'      => $started_at,
            'finished_at'     => $finished_at,
            'duration_sec'    => max(0, strtotime($finished_at) - strtotime($started_at)),
            'summary'         => array(
                'total'   => $total,
                'success' => $success,
                'failed'  => $failed,
            ),
            'overall_status'  => self::overall_status($success, $failed, $total),
            'overall_message' => self::build_overall_message($trigger, $success, $failed, $total),
            'items'           => $items,
        );

        $history = get_option(self::OPTION_KEY, array());
        if (! is_array($history)) {
            $history = array();
        }

        array_unshift($history, $run);
        $history = array_slice($history, 0, self::MAX_RUNS);

        update_option(self::OPTION_KEY, $history, false);

        return $run;
    }

    /**
     * @return array<int, array>
     */
    public static function get_runs($limit = 15)
    {
        $history = get_option(self::OPTION_KEY, array());
        if (! is_array($history)) {
            return array();
        }

        return array_slice($history, 0, max(1, (int) $limit));
    }

    public static function trigger_label($trigger)
    {
        $labels = array(
            'cron' => 'بروزرسانی خودکار (کرون)',
            'bulk' => 'بروزرسانی دسته‌جمعی',
        );

        return isset($labels[ $trigger ]) ? $labels[ $trigger ] : $trigger;
    }

    private static function overall_status($success, $failed, $total)
    {
        if ($total === 0) {
            return 'empty';
        }

        if ($failed === 0) {
            return 'success';
        }

        if ($success === 0) {
            return 'failed';
        }

        return 'partial';
    }

    private static function build_overall_message($trigger, $success, $failed, $total)
    {
        if ($total === 0) {
            return 'هیچ محصولی با کد محصول برای بروزرسانی یافت نشد.';
        }

        $label = self::trigger_label($trigger);

        if ($failed === 0) {
            return sprintf('%s انجام شد؛ همه %d محصول با موفقیت بروزرسانی شدند.', $label, $success);
        }

        if ($success === 0) {
            return sprintf('%s انجام شد؛ همه %d محصول ناموفق بودند (قیمت قبلی حفظ شد).', $label, $failed);
        }

        return sprintf(
            '%s انجام شد؛ موفق: %d، ناموفق: %d از %d محصول. برای موارد ناموفق جزئیات را ببینید.',
            $label,
            $success,
            $failed,
            $total
        );
    }
}