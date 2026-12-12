<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Job extends CI_Controller {
    public function __construct() {
        parent::__construct();
        $this->load->model('Job_model');
        $this->load->model('Menu_model');
        $this->load->library('session');
        $this->load->helper('url');
        $this->load->helper('text');
        $this->load->helper('captcha');
        $this->load->helper('job');
    }

    // other methods...

    // Captcha image for the login popup in the shared header (same as other pages).
    private function generate_captcha()
    {
        $config = [
            'img_path' => './captcha/',
            'img_url' => base_url('captcha'),
            'font_path' => FCPATH . 'system/fonts/texb.ttf',
            'img_width' => 150,
            'img_height' => 40,
            'word_length' => 5,
            'font_size' => 20,
            'expiration' => 300,
            'pool' => '0123456789abcdefghijklmnopqrstuvwxyz'
        ];

        $captcha = create_captcha($config);
        $this->session->set_userdata('captcha_word', $captcha['word']);
        return $captcha['image'];
    }

    public function view($id = null) {
        if ($id === null) {
            show_404();
            return;
        }

        $job = $this->Job_model->get_job($id);
        if (empty($job)) {
            show_404();
            return;
        }

        $data['job'] = $job;

        // ---------- SEO values (title/description/canonical are output by includes/header.php) ----------
        $job_url = base_url('job/view/' . (int) $job['id']);
        $plain   = trim(preg_replace('/\s+/', ' ', strip_tags((string) $job['description'])));

        $mb_len = function ($s) { return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s); };
        $mb_cut = function ($s, $n) { return function_exists('mb_substr') ? mb_substr($s, 0, $n) : substr($s, 0, $n); };

        $role = trim((string) $job['title']);
        $emp  = trim((string) $job['company']);
        $loc  = trim((string) ($job['location'] ?? ''));
        // City = second-to-last comma part once a trailing country is removed
        // ("Near Forest Office, Koderma, Jharkhand, India" -> Koderma); a single part is used as is.
        $loc_parts = array_values(array_filter(array_map('trim', explode(',', $loc)), 'strlen'));
        if (count($loc_parts) > 1 && preg_match('/^(india|uae|united arab emirates)$/i', end($loc_parts))) {
            array_pop($loc_parts);
        }
        $city = count($loc_parts) >= 2 ? $loc_parts[count($loc_parts) - 2] : (isset($loc_parts[0]) ? $loc_parts[0] : '');
        $at_place = ($city !== '') ? ', ' . $city : '';

        $ts_posted = (!empty($job['created_at']) && strtotime($job['created_at']) !== false)
            ? strtotime($job['created_at']) : time();
        $ts_last = (!empty($job['last_date']) && strtotime($job['last_date']) !== false)
            ? strtotime($job['last_date']) : null;

        // Expired job (last_date before today): page stays live and indexable (HTTP 200)
        $data['job_expired'] = ($ts_last !== null && date('Y-m-d', $ts_last) < date('Y-m-d'));

        // Closing date for the JobPosting schema; if the employer gave none, assume 60 days after posting
        $data['valid_through'] = date('Y-m-d', $ts_last !== null ? $ts_last : strtotime('+60 days', $ts_posted)) . 'T23:59:59+05:30';

        // ---- <title> : <= 60 chars. "[Role] Vacancy at [Employer], [City] – [Mon YYYY]" ----
        if ($data['job_expired']) {
            $title_opts = [
                $role . ' at ' . $emp . $at_place . ' (Closed)',
                $role . ' at ' . $emp . ' (Closed)',
            ];
        } else {
            $title_opts = [
                $role . ' Vacancy at ' . $emp . $at_place . ' – ' . date('M Y', $ts_posted),
                $role . ' Vacancy at ' . $emp . $at_place,
                $role . ' Vacancy at ' . $emp,
                $role . ' at ' . $emp,
                // Employer name too long: use the city instead of cutting the name mid-word
                ($city !== '' ? $role . ' Vacancy in ' . $city . ' – ' . date('M Y', $ts_posted) : $role . ' Vacancy – ' . date('M Y', $ts_posted)),
                ($city !== '' ? $role . ' Vacancy in ' . $city : $role . ' Vacancy'),
            ];
        }
        if ($data['job_expired']) {
            $title_opts[] = ($city !== '' ? $role . ' in ' . $city : $role) . ' (Closed)';
        }
        $title_opts[] = $role;
        $seo_title = null;
        foreach ($title_opts as $opt) {
            if ($mb_len($opt) <= 60) { $seo_title = $opt; break; }
        }
        if ($seo_title === null) {
            // Last resort: cut the role at a word boundary
            $seo_title = preg_replace('/\s+\S*$/u', '', $mb_cut($role, 59)) . '…';
        }

        // ---- meta description : 120-158 chars ----
        if ($data['job_expired']) {
            $desc = $role . ' vacancy at ' . $emp . $at_place . ' has closed. Browse more open jobs on SahajJobs.';
        } else {
            $salary = trim((string) ($job['salary'] ?? ''));
            $exp    = trim((string) ($job['experience'] ?? ''));
            $last   = $ts_last !== null ? date('d M Y', $ts_last) : '';
            $head   = $emp . ' is hiring a ' . $role . ($city !== '' ? ' in ' . $city : '') . '.';
            $tail   = ' Check eligibility and apply free on SahajJobs.';
            $desc   = '';
            // Try the richest version first, drop details until it fits in 158 chars
            foreach ([[1, 1, 1], [1, 0, 1], [0, 0, 1], [0, 0, 0]] as $use) {
                $mid = '';
                if ($use[0] && $salary !== '') { $mid .= ' Salary ' . $salary . '.'; }
                if ($use[1] && $exp !== '')    { $mid .= ' Experience ' . $exp . '.'; }
                if ($use[2] && $last !== '')   { $mid .= ' Last date ' . $last . '.'; }
                $desc = $head . $mid . $tail;
                if ($mb_len($desc) <= 158) { break; }
            }
            // Too short: add the start of the job description
            if ($mb_len($desc) < 120 && $plain !== '') {
                $desc = $head . ' ' . $plain;
            }
        }
        if ($mb_len($desc) > 158) {
            $desc = rtrim($mb_cut($desc, 157));
            $desc = preg_replace('/\s+\S*$/u', '', $desc) . '…';
        }

        $data['seo'] = (object) [
            'title'       => $seo_title,
            'description' => $desc,
            'keywords'    => strtolower($role . ', ' . $emp . ', jobs'
                             . (!empty($job['industry']) ? ', ' . $job['industry'] . ' jobs' : '')),
        ];

        // H1 shown on the page: "[Role] – [Employer], [City]"
        $data['seo_h1'] = $role . ' – ' . $emp . $at_place;

        // Open Graph + JobPosting schema, injected into the <head> by the header via $extra_head
        $data['seo_job_url']  = $job_url;
        $data['seo_og_title'] = trim($role . ' at ' . $emp . ($loc !== '' ? ' - ' . $loc : ''));
        $data['seo_desc']     = $desc;
        $data['extra_head']   = $this->load->view('job_seo_head', $data, TRUE);

        // ---------- Shared site layout (same as the other pages) ----------
        $data['captcha_image'] = $this->generate_captcha();
        $data['menu']          = $this->Menu_model->get_menu();

        $user_id = $this->session->userdata('user_id');
        $this->load->view(!empty($user_id) ? 'includes/login_header' : 'includes/header', $data);
        $this->load->view('job_detail_view', $data);
        $this->load->view('includes/footer', $data);
    }
}
