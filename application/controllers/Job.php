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
        $city = job_city($loc);
        $at_place = ($city !== '') ? ', ' . $city : '';

        $ts_posted = (!empty($job['created_at']) && strtotime($job['created_at']) !== false)
            ? strtotime($job['created_at']) : time();
        $ts_last = (!empty($job['last_date']) && strtotime($job['last_date']) !== false)
            ? strtotime($job['last_date']) : null;

        // Expired job: page stays live and indexable (HTTP 200)
        $data['job_expired'] = job_is_expired($job);

        // Closing date for the JobPosting schema; if the employer gave none, assume 60 days after posting
        $data['valid_through'] = date('Y-m-d', $ts_last !== null ? $ts_last : strtotime('+60 days', $ts_posted)) . 'T23:59:59+05:30';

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
            'title'       => job_page_title($job),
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

        // ---------- Three-panel layout: job list | this job | featured companies ----------
        $this->load->model('Jobsearch_model');
        $jobs = $this->Jobsearch_model->get_jobs();

        // Closed jobs are hidden from the list, so add the requested one back at the top
        if (!in_array((int) $job['id'], array_map('intval', array_column($jobs, 'id')), true)) {
            array_unshift($jobs, $this->Jobsearch_model->get_listing_job($job['id']));
        }
        foreach ($jobs as &$row) {
            $row['seo_title']  = job_page_title($row);
            $row['is_expired'] = job_is_expired($row);
            if ((int) $row['id'] === (int) $job['id']) {
                $row['heading'] = $data['seo_h1'];
            }
        }
        unset($row);

        $data['jobs']               = $jobs;
        $data['selected_job_id']    = (int) $job['id'];
        $data['selected_job']       = $job; // the view's list loop reuses $job
        $data['featured_companies'] = $this->Jobsearch_model->get_featured_companies(50);
        $data['companies']          = $this->Jobsearch_model->get_companies();

        $user_id = $this->session->userdata('user_id');
        $this->load->view(!empty($user_id) ? 'includes/login_header' : 'includes/header', $data);
        $this->load->view('job_search', $data);
        $this->load->view('includes/footer', $data);
    }
}
