<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Extra <head> tags for /job/view/<id>: Open Graph + JobPosting JSON-LD.
 * Rendered by Job::view() and injected into includes/header.php via $extra_head.
 * Needs: $job, $seo_job_url, $seo_og_title, $seo_desc, $valid_through
 *
 * Expired jobs are NOT noindexed: the page stays indexable, and the past
 * validThrough date tells Google to remove the job-listing rich result.
 */
?>
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="SahajJobs">
  <meta property="og:title" content="<?= escape($seo_og_title) ?>">
  <meta property="og:description" content="<?= escape($seo_desc) ?>">
  <meta property="og:url" content="<?= escape($seo_job_url) ?>">
<?php
// JobPosting structured data (Google for Jobs).
// Country is required by Google. Location is free text, so detect it:
//   UAE keywords -> AE ; other known foreign countries -> skip schema ; otherwise India (IN).
$seo_loc = (string) ($job['location'] ?? '');
$seo_plain = trim(preg_replace('/\s+/', ' ', strip_tags((string) $job['description'])));
$seo_country = null;
if (preg_match('/emirates|\buae\b|dubai|abu dhabi|sharjah|ajman|ras al/i', $seo_loc)) {
    $seo_country = 'AE';
} elseif (!preg_match('/saudi|qatar|kuwait|oman|bahrain|usa|united states|u\.s\.|united kingdom|\buk\b|canada|australia|singapore|germany|france|europe/i', $seo_loc)) {
    $seo_country = 'IN';
}

// Employment type (free text column -> schema.org enum)
$seo_types = [
    'full time' => 'FULL_TIME', 'full-time' => 'FULL_TIME', 'fulltime' => 'FULL_TIME', 'permanent' => 'FULL_TIME',
    'part time' => 'PART_TIME', 'part-time' => 'PART_TIME', 'parttime' => 'PART_TIME',
    'contract' => 'CONTRACTOR', 'contractual' => 'CONTRACTOR', 'freelance' => 'CONTRACTOR',
    'internship' => 'INTERN', 'intern' => 'INTERN',
    'temporary' => 'TEMPORARY',
];
$seo_emp = $seo_types[strtolower(trim((string) ($job['job_type'] ?? '')))] ?? null;

// Salary: free text such as "₹30,000 - ₹50,000 a year" -> MonetaryAmount. Omitted if it cannot be parsed.
$seo_salary_schema = null;
$seo_salary_txt = (string) ($job['salary'] ?? '');
if ($seo_salary_txt !== '' && preg_match_all('/\d[\d,]*(?:\.\d+)?/', $seo_salary_txt, $seo_m)) {
    $seo_nums = [];
    foreach ($seo_m[0] as $n) {
        $v = (float) str_replace(',', '', $n);
        if ($v > 0) { $seo_nums[] = $v; }
    }
    if ($seo_nums) {
        $seo_min = min($seo_nums);
        $seo_max = max($seo_nums);
        if (preg_match('/lpa|lakh|lac/i', $seo_salary_txt)) { // "3-5 LPA"
            $seo_min *= 100000;
            $seo_max *= 100000;
        }
        if (strpos($seo_salary_txt, '₹') !== false || preg_match('/\binr\b|\brs\b/i', $seo_salary_txt)) {
            $seo_cur = 'INR';
        } elseif (stripos($seo_salary_txt, 'AED') !== false) {
            $seo_cur = 'AED';
        } elseif (strpos($seo_salary_txt, '£') !== false) {
            $seo_cur = 'GBP';
        } elseif (strpos($seo_salary_txt, '€') !== false) {
            $seo_cur = 'EUR';
        } elseif (strpos($seo_salary_txt, '$') !== false) {
            $seo_cur = 'USD';
        } else {
            $seo_cur = ($seo_country === 'AE') ? 'AED' : 'INR';
        }
        $seo_unit = 'YEAR';
        if (preg_match('/hour/i', $seo_salary_txt))       { $seo_unit = 'HOUR'; }
        elseif (preg_match('/day|daily/i', $seo_salary_txt)) { $seo_unit = 'DAY'; }
        elseif (preg_match('/week/i', $seo_salary_txt))   { $seo_unit = 'WEEK'; }
        elseif (preg_match('/month/i', $seo_salary_txt))  { $seo_unit = 'MONTH'; }

        $seo_qv = ['@type' => 'QuantitativeValue', 'unitText' => $seo_unit];
        if ($seo_min == $seo_max) {
            $seo_qv['value'] = $seo_min;
        } else {
            $seo_qv['minValue'] = $seo_min;
            $seo_qv['maxValue'] = $seo_max;
        }
        $seo_salary_schema = ['@type' => 'MonetaryAmount', 'currency' => $seo_cur, 'value' => $seo_qv];
    }
}

if ($seo_country && !empty($job['title']) && !empty($job['company']) && $seo_plain !== '') {
    $schema = [
        '@context'           => 'https://schema.org',
        '@type'              => 'JobPosting',
        'title'              => $job['title'],
        'description'        => format_description_html($job['description']),
        'identifier'         => ['@type' => 'PropertyValue', 'name' => 'SahajJobs', 'value' => (string) $job['id']],
        'hiringOrganization' => [
            '@type' => 'Organization',
            'name'  => $job['company'],
            'logo'  => base_url('ALL_UPLOADS/images/SahajJOB2.png'),
        ],
        'jobLocation'        => [
            '@type'   => 'Place',
            'address' => [
                '@type'           => 'PostalAddress',
                'addressLocality' => $seo_loc,
                'addressCountry'  => $seo_country,
            ],
        ],
        'directApply'        => false, // the Apply button sends users to SahajJobs register/login
        'url'                => $seo_job_url,
    ];
    if (!empty($job['created_at'])) {
        $schema['datePosted'] = date('Y-m-d', strtotime($job['created_at']));
    }
    // Always present (computed in Job::view()); a past date marks an expired job
    if (!empty($valid_through)) {
        $schema['validThrough'] = $valid_through;
    }
    if ($seo_emp) {
        $schema['employmentType'] = $seo_emp;
    }
    if (!empty($job['industry'])) {
        $schema['industry'] = $job['industry'];
    }
    if ($seo_salary_schema) {
        $schema['baseSalary'] = $seo_salary_schema;
    }
    // Remote / work-from-home jobs
    if (preg_match('/remote|work from home|wfh/i', (string) ($job['work_mode'] ?? ''))) {
        $schema['jobLocationType'] = 'TELECOMMUTE';
        $schema['applicantLocationRequirements'] = [
            '@type' => 'Country',
            'name'  => $seo_country === 'AE' ? 'United Arab Emirates' : 'India',
        ];
    }
?>
  <script type="application/ld+json"><?= json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<?php } ?>
