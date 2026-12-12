<?php defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Helpers for the public job page (/job/view/<id>).
 * Moved out of views/job_detail_view.php so the SEO head and the page body can both use them.
 */

if (!function_exists('escape')) {
    function escape($s)
    {
        return html_escape($s);
    }
}

if (!function_exists('format_description_html')) {
    function format_description_html($text)
    {
        if (empty($text))
            return '';
        $lines = preg_split("/\r\n|\n|\r/", $text);
        $html = '';
        $inList = false;
        $headerStartedList = false;

        foreach ($lines as $raw) {
            $raw = str_replace("\t", ' ', $raw);
            $trim = trim($raw);

            // explicit bullets
            if (preg_match('/^\s*([-*•]|\d+\.)\s+/', $raw)) {
                if (!$inList) {
                    $html .= '<ul>';
                    $inList = true;
                    $headerStartedList = false;
                }
                $item = preg_replace('/^\s*([-*•]|\d+\.)\s*/', '', $raw);
                $html .= '<li>' . html_escape($item) . '</li>';
                continue;
            }

            // header lines ending with colon OR keywords
            if ($trim !== '' && (preg_match('/:\s*$/', $trim) || preg_match('/\b(key\s+responsibil|responsibil|requirements?|benefits?)\b/i', $trim))) {
                if ($inList) {
                    $html .= '</ul>';
                    $inList = false;
                }
                $headerStartedList = true;
                $html .= '<p><strong>' . html_escape(rtrim($trim, ':')) . '</strong></p>';
                continue;
            }

            if ($trim === '') {
                if ($headerStartedList) {
                    continue;
                } else {
                    if ($inList) {
                        $html .= '</ul>';
                        $inList = false;
                    }
                    $headerStartedList = false;
                    continue;
                }
            }

            if ($headerStartedList) {
                if (!$inList) {
                    $html .= '<ul>';
                    $inList = true;
                }
                $html .= '<li>' . html_escape($trim) . '</li>';
                continue;
            }

            if ($inList) {
                $html .= '</ul>';
                $inList = false;
            }
            $html .= '<p>' . html_escape($trim) . '</p>';
        }

        if ($inList)
            $html .= '</ul>';
        return $html;
    }
}

if (!function_exists('job_city')) {
    // City = second-to-last comma part once a trailing country is removed
    // ("Near Forest Office, Koderma, Jharkhand, India" -> Koderma); a single part is used as is.
    function job_city($location)
    {
        $parts = array_values(array_filter(array_map('trim', explode(',', (string) $location)), 'strlen'));
        if (count($parts) > 1 && preg_match('/^(india|uae|united arab emirates)$/i', end($parts))) {
            array_pop($parts);
        }
        if (count($parts) >= 2) {
            return $parts[count($parts) - 2];
        }
        return isset($parts[0]) ? $parts[0] : '';
    }
}

if (!function_exists('job_is_expired')) {
    // Expired = last_date before today
    function job_is_expired($job)
    {
        $ts = !empty($job['last_date']) ? strtotime($job['last_date']) : false;
        return $ts !== false && date('Y-m-d', $ts) < date('Y-m-d');
    }
}

if (!function_exists('job_page_title')) {
    // <title> for /job/view/<id>, <= 60 chars: "[Role] Vacancy at [Employer], [City] – [Mon YYYY]"
    function job_page_title($job)
    {
        $len = function ($s) { return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s); };
        $cut = function ($s, $n) { return function_exists('mb_substr') ? mb_substr($s, 0, $n) : substr($s, 0, $n); };

        $role = trim((string) $job['title']);
        $emp  = trim((string) $job['company']);
        $city = job_city(isset($job['location']) ? $job['location'] : '');
        $at_place = ($city !== '') ? ', ' . $city : '';

        $ts_posted = (!empty($job['created_at']) && strtotime($job['created_at']) !== false)
            ? strtotime($job['created_at']) : time();
        $month = date('M Y', $ts_posted);

        if (job_is_expired($job)) {
            $options = [
                $role . ' at ' . $emp . $at_place . ' (Closed)',
                $role . ' at ' . $emp . ' (Closed)',
                ($city !== '' ? $role . ' in ' . $city : $role) . ' (Closed)',
            ];
        } else {
            $options = [
                $role . ' Vacancy at ' . $emp . $at_place . ' – ' . $month,
                $role . ' Vacancy at ' . $emp . $at_place,
                $role . ' Vacancy at ' . $emp,
                $role . ' at ' . $emp,
                // Employer name too long: use the city instead of cutting the name mid-word
                ($city !== '' ? $role . ' Vacancy in ' . $city . ' – ' . $month : $role . ' Vacancy – ' . $month),
                ($city !== '' ? $role . ' Vacancy in ' . $city : $role . ' Vacancy'),
            ];
        }
        $options[] = $role;

        foreach ($options as $option) {
            if ($len($option) <= 60) {
                return $option;
            }
        }
        // Last resort: cut the role at a word boundary
        return preg_replace('/\s+\S*$/u', '', $cut($role, 59)) . '…';
    }
}
