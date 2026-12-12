<?php
use PHPUnit\Framework\TestCase;
require_once __DIR__ . '/../src/db/index.php';

// runs the app on PHP's built-in server and sends real requests to it
class HttpTest extends TestCase
{
    private const HOST = '127.0.0.1:8099';
    private static $server;
    private string $cookie = '';
    private ?array $ana = null;

    public static function setUpBeforeClass(): void
    {
        $public = __DIR__ . '/../public';
        self::$server = proc_open(
            [PHP_BINARY, '-S', self::HOST, '-t', $public, "$public/index.php"],
            [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
            $pipes
        );
        for ($try = 0; $try < 50; $try++) {
            if (@fsockopen('127.0.0.1', 8099)) {
                return;
            }
            usleep(100000);
        }
        throw new RuntimeException('The test server did not start.');
    }

    protected function tearDown(): void
    {
        if ($this->ana) {
            db()->execute_query("UPDATE interns SET deployed_on = ? WHERE internid = ?", [$this->ana['deployed'], $this->ana['internid']]);
        }
    }

    // whether Ana has a week open depends on today and on what was sent in the browser,
    // so her start date moves back a week at a time until one is open. tearDown puts it back
    private function anaWithAnOpenWeek(): array
    {
        $this->ana = db()->execute_query("SELECT internid, adviserid, DATE_FORMAT(deployed_on, '%Y-%m-%d') AS deployed FROM interns WHERE studentid = 2299003")->fetch_assoc();
        $deployed = new DateTimeImmutable($this->ana['deployed']);
        for ($tries = 0; $tries < 20; $tries++) {
            $now = reportingWeek($deployed->format('Y-m-d'), getDueRules($this->ana['adviserid']), getReportedWeeks($this->ana['internid']), date('Y-m-d'));
            if ($now['week'] !== null) {
                break;
            }
            $deployed = $deployed->modify('-7 days');
        }
        db()->execute_query("UPDATE interns SET deployed_on = ? WHERE internid = ?", [$deployed->format('Y-m-d'), $this->ana['internid']]);
        return $now;
    }

    public static function tearDownAfterClass(): void
    {
        proc_terminate(self::$server);
    }

    private function request(string $method, string $path, array $form = []): array
    {
        $curl = curl_init('http://' . self::HOST . $path);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_COOKIE => $this->cookie,
        ]);
        if ($method === 'POST') {
            curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($form));
        }
        $response = curl_exec($curl);
        $headerSize = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
        $headers = substr($response, 0, $headerSize);

        // keep the newest session cookie
        if (preg_match_all('/^Set-Cookie: ([^;]+)/mi', $headers, $cookies)) {
            $this->cookie = end($cookies[1]);
        }
        return [
            'status' => curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
            'location' => preg_match('/^Location: (.+)$/mi', $headers, $match) ? trim($match[1]) : null,
            'body' => substr($response, $headerSize),
        ];
    }

    private function tokenFrom(string $body): string
    {
        preg_match('/name="csrf_token" value="([^"]+)"/', $body, $match);
        return $match[1];
    }

    private function logIn(string $id, string $password): array
    {
        $token = $this->tokenFrom($this->request('GET', '/login')['body']);
        return $this->request('POST', '/login', ['csrf_token' => $token, 'id' => $id, 'password' => $password]);
    }

    public function testLoginPageLoads(): void
    {
        $response = $this->request('GET', '/login');

        $this->assertSame(200, $response['status']);
        $this->assertStringContainsString('Student ID', $response['body']);
    }

    public function testLoggedOutVisitorIsSentToLogin(): void
    {
        $response = $this->request('GET', '/requirements');

        $this->assertSame(302, $response['status']);
        $this->assertSame('/student/login', $response['location']);
    }

    public function testLoginWithoutCsrfTokenIsRefused(): void
    {
        $response = $this->request('POST', '/login', ['id' => '2299001', 'password' => '1234']);

        $this->assertSame(403, $response['status']);
    }

    public function testWrongPasswordShowsAnError(): void
    {
        $response = $this->logIn('2299001', 'wrong-password');

        $this->assertSame(401, $response['status']);
        $this->assertStringContainsString('Your student ID or password is wrong', $response['body']);
    }

    public function testRightPasswordOpensTheRequirementsPage(): void
    {
        $this->assertSame(302, $this->logIn('2299001', '1234')['status']);
        $this->assertSame(200, $this->request('GET', '/requirements')['status']);
    }

    public function testLogoutEndsTheSession(): void
    {
        $this->logIn('2299001', '1234');
        $token = $this->tokenFrom($this->request('GET', '/requirements')['body']);

        $this->request('POST', '/logout', ['csrf_token' => $token]);

        $this->assertSame(302, $this->request('GET', '/requirements')['status']);
    }
    
    public function testTooShortNewPasswordIsRefused(): void
    {
        $this->logIn('2299001', '1234');
        $token = $this->tokenFrom($this->request('GET', '/account/password')['body']);

        $response = $this->request('POST', '/account/password', [
            'csrf_token' => $token,
            'currentPassword' => '1234',
            'newPassword' => 'short',
            'confirmPassword' => 'short',
        ]);

        $this->assertSame(400, $response['status']);
        $this->assertStringContainsString('Use at least 15 characters.', $response['body']);
    }

    public function testLoggedInPagesIncludeTheIdleWarning(): void
    {
        $this->logIn('2299001', '1234');

        $this->assertStringContainsString('id="idle-warning"', $this->request('GET', '/requirements')['body']);
    }

    public function testKeepAliveAnswersWithNoContentWhenLoggedIn(): void
    {
        $this->logIn('2299001', '1234');

        $this->assertSame(204, $this->request('GET', '/session/keep-alive')['status']);
    }

    public function testKeepAliveSendsLoggedOutVisitorsToLogin(): void
    {
        $this->assertSame(302, $this->request('GET', '/session/keep-alive')['status']);
    }

    public function testAFinishedInternSeesTheirDashboardButCannotSubmit(): void
    {
        db()->execute_query("UPDATE interns SET status = 'FINISHED', finished_on = '2026-12-18' WHERE internid = 300");
        try {
            $this->logIn('2299001', '1234');

            $this->assertSame('/student/dashboard', $this->request('GET', '/')['location']);
            $this->assertStringContainsString('You finished your OJT on December 18, 2026', $this->request('GET', '/dashboard')['body']);
            $this->assertStringNotContainsString('Submit a report', $this->request('GET', '/weekly-reports')['body']);
        } finally {
            db()->execute_query("UPDATE interns SET status = 'PENDING', finished_on = NULL WHERE internid = 300");
        }
    }

    public function testAnInternStillOnboardingCanReadAnnouncements(): void
    {
        db()->execute_query("INSERT INTO announcements (senderid, subject, message) VALUES (1, 'Http test post', 'hello')");
        try {
            $this->logIn('2299001', '1234');
            $response = $this->request('GET', '/announcements');

            $this->assertSame(200, $response['status']);
            $this->assertStringContainsString('Http test post', $response['body']);
        } finally {
            db()->execute_query("DELETE FROM announcements WHERE subject = 'Http test post'");
        }
    }

    public function testTheAdvisersRemarkShowsInTheThreadAndTheInternCanReply(): void
    {
        $before = db()->execute_query("SELECT status FROM internrequirements WHERE internid = 300 AND reqid = 1")->fetch_assoc();
        $version = (int) db()->execute_query("SELECT COALESCE(MAX(version_no), 0) + 1 FROM requirement_versions WHERE internid = 300 AND reqid = 1")->fetch_row()[0];
        db()->execute_query("UPDATE internrequirements SET status = 'APPROVED' WHERE internid = 300 AND reqid = 1");
        db()->execute_query("INSERT INTO requirement_versions (internid, reqid, version_no) VALUES (300, 1, ?)", [$version]);
        db()->execute_query("INSERT INTO item_remarks (internid, reqid, version_no, author, decision, body) VALUES (300, 1, ?, 'ADVISER', 'APPROVED', 'Approved, thank you')", [$version]);
        try {
            $this->logIn('2299001', '1234');
            $page = $this->request('GET', '/requirements')['body'];
            $this->assertStringContainsString('Approved, thank you', $page);

            $sent = $this->request('POST', '/remarks', ['csrf_token' => $this->tokenFrom($page), 'kind' => 'requirement', 'item_id' => 1, 'body' => '<b>Thank you</b>']);

            $this->assertSame('/student/requirements', $sent['location']);
            $this->assertStringContainsString('&lt;b&gt;Thank you&lt;/b&gt;', $this->request('GET', '/requirements')['body']);
        } finally {
            db()->execute_query("DELETE FROM item_remarks WHERE internid = 300 AND reqid = 1");
            db()->execute_query("DELETE FROM requirement_versions WHERE internid = 300 AND reqid = 1 AND version_no = ?", [$version]);
            db()->execute_query("UPDATE internrequirements SET status = ? WHERE internid = 300 AND reqid = 1", [$before['status']]);
        }
    }

    public function testTheInternCanUnsubmitUntilTheAdviserOpensIt(): void
    {
        $before = db()->execute_query("SELECT status, adviser_opened_at FROM internrequirements WHERE internid = 300 AND reqid = 1")->fetch_assoc();
        $version = (int) db()->execute_query("SELECT COALESCE(MAX(version_no), 0) + 1 FROM requirement_versions WHERE internid = 300 AND reqid = 1")->fetch_row()[0];
        db()->execute_query("UPDATE internrequirements SET status = 'SUBMITTED', adviser_opened_at = NULL WHERE internid = 300 AND reqid = 1");
        db()->execute_query("INSERT INTO requirement_versions (internid, reqid, version_no) VALUES (300, 1, ?)", [$version]);
        try {
            $this->logIn('2299001', '1234');
            $page = $this->request('GET', '/requirements')['body'];
            $this->assertStringContainsString('>Unsubmit</button>', $page);

            $sent = $this->request('POST', '/unsubmit', ['csrf_token' => $this->tokenFrom($page), 'kind' => 'requirement', 'item_id' => 1]);

            $this->assertSame('/student/requirements', $sent['location']);
            $this->assertSame('PENDING', db()->execute_query("SELECT status FROM internrequirements WHERE internid = 300 AND reqid = 1")->fetch_row()[0]);

            db()->execute_query("UPDATE internrequirements SET status = 'SUBMITTED', adviser_opened_at = NOW() WHERE internid = 300 AND reqid = 1");
            $page = $this->request('GET', '/requirements')['body'];
            $this->assertStringNotContainsString('>Unsubmit</button>', $page);
            $this->assertStringContainsString('Opened by', $page);
        } finally {
            db()->execute_query("DELETE FROM item_remarks WHERE internid = 300 AND reqid = 1");
            db()->execute_query("DELETE FROM requirement_versions WHERE internid = 300 AND reqid = 1 AND version_no = ?", [$version]);
            db()->execute_query("UPDATE internrequirements SET status = ?, adviser_opened_at = ? WHERE internid = 300 AND reqid = 1", [$before['status'], $before['adviser_opened_at']]);
        }
    }

    public function testADeployedInternSeesTheWeekToReportAndWhenItIsDue(): void
    {
        $now = $this->anaWithAnOpenWeek();
        $this->logIn('2299003', '1234');

        $body = $this->request('GET', '/weekly-reports')['body'];

        $this->assertStringContainsString('Week ' . $now['week'] . ' report', $body);
        $this->assertStringContainsString('due ' . $now['due']->format('l, M j') . ', 12 noon', $body);
        $this->assertStringNotContainsString('name="weeknumber"', $body);
        $this->assertStringContainsString('accepts', $body);
        $this->assertStringContainsString('a medical certificate only.', $body);
    }

    public function testAWeeklyReportWithAMistakeKeepsWhatTheInternTyped(): void
    {
        $now = $this->anaWithAnOpenWeek();
        $firstDay = reportDays($now['range'])[0]['date'];
        $this->logIn('2299003', '1234');
        $token = $this->tokenFrom($this->request('GET', '/weekly-reports')['body']);

        $response = $this->request('POST', '/weekly-reports', [
            'csrf_token' => $token,
            'shown_week' => $now['week'],
            'days' => [$firstDay => ['am_in' => '08:00', 'am_out' => '12:00']],
            'accomplishment' => 'Wrote tests',
        ]);

        $this->assertSame(400, $response['status']);
        $this->assertStringContainsString('Attach the copy your supervisor signed.', $response['body']);
        $this->assertStringContainsString('value="08:00"', $response['body']);
        $this->assertStringContainsString('Wrote tests', $response['body']);
    }

    public function testANoWorkWeekWithoutAReasonKeepsTheDetails(): void
    {
        $now = $this->anaWithAnOpenWeek();
        $this->logIn('2299003', '1234');
        $page = $this->request('GET', '/weekly-reports?week=no-work')['body'];
        $this->assertStringContainsString('Send for week ' . $now['week'], $page);

        $response = $this->request('POST', '/weekly-reports/no-work', [
            'csrf_token' => $this->tokenFrom($page),
            'details' => 'Office closed for the holiday',
        ]);

        $this->assertSame(400, $response['status']);
        $this->assertStringContainsString('Choose why there was no work this week.', $response['body']);
        $this->assertStringContainsString('Office closed for the holiday', $response['body']);
        $this->assertStringContainsString('aria-current="page">No work this week', $response['body']);
    }

    public function testAWeeklyReportForAWeekThatIsNoLongerOpenIsNotSaved(): void
    {
        $now = $this->anaWithAnOpenWeek();
        $this->logIn('2299003', '1234');
        $token = $this->tokenFrom($this->request('GET', '/weekly-reports')['body']);
        $before = getWeeklyReports($this->ana['internid']);

        $response = $this->request('POST', '/weekly-reports', ['csrf_token' => $token, 'shown_week' => $now['week'] + 50, 'accomplishment' => 'old tab']);

        $this->assertSame('/student/weekly-reports', $response['location']);
        $this->assertStringContainsString('The week to report changed. Check it below and send again.', $this->request('GET', '/weekly-reports')['body']);
        $this->assertEquals($before, getWeeklyReports($this->ana['internid']));
    }

    public function testANoWorkWeekSentTwiceIsSavedOnce(): void
    {
        $now = $this->anaWithAnOpenWeek();
        $this->logIn('2299003', '1234');
        $page = $this->request('GET', '/weekly-reports?week=no-work')['body'];
        $form = ['csrf_token' => $this->tokenFrom($page), 'shown_week' => $now['week'], 'no_work_reason' => 'HOLIDAY', 'details' => 'Http test double click'];
        try {
            $this->assertSame(302, $this->request('POST', '/weekly-reports/no-work', $form)['status']);
            $this->request('POST', '/weekly-reports/no-work', $form);

            $this->assertStringContainsString("You already sent your week {$now['week']} report.", $this->request('GET', '/weekly-reports')['body']);
            $saved = db()->execute_query("SELECT weeknumber FROM weeklyreports WHERE internid = ? AND workdescription = 'Http test double click'", [$this->ana['internid']])->fetch_all();
            $this->assertSame([[$now['week']]], $saved);
        } finally {
            db()->execute_query("DELETE FROM weeklyreports WHERE internid = ? AND workdescription = 'Http test double click'", [$this->ana['internid']]);
        }
    }

    public function testAWithdrawnInternOnlySeesTheWithdrawnPage(): void
    {
        db()->execute_query("UPDATE interns SET status = 'WITHDRAWN' WHERE internid = 300");
        try {
            $this->logIn('2299001', '1234');
            $response = $this->request('GET', '/requirements');

            $this->assertSame(403, $response['status']);
            $this->assertStringContainsString('You were withdrawn from the OJT', $response['body']);
        } finally {
            db()->execute_query("UPDATE interns SET status = 'PENDING' WHERE internid = 300");
        }
    }

    // Henry Taylor (intern 57) is still choosing in the demo data; log in as him first
    private function henryChooses(array $choices): array
    {
        $page = $this->request('GET', '/choose-company')['body'];
        return $this->request('POST', '/company-choices', ['csrf_token' => $this->tokenFrom($page), 'choices' => $choices]);
    }

    public function testAnInternStillChoosingSeesThePartnerCompanies(): void
    {
        $this->logIn('2226913', '1234');
        $page = $this->request('GET', '/choose-company')['body'];

        $this->assertStringContainsString('Companies you want', $page);
        $this->assertStringContainsString('name="choices[]"', $page);
        $this->assertStringContainsString('Accenture', $page);
    }

    public function testCompanyChoicesAreSavedInOrder(): void
    {
        $this->logIn('2226913', '1234');
        try {
            $response = $this->henryChooses(['2', '1', '']);

            $this->assertSame('/student/choose-company', $response['location']);
            $saved = getCompanyChoices(57);
            $this->assertSame([1 => 2, 2 => 1], array_column($saved, 'companyid', 'choice_rank'));
            $this->assertSame('ENROLLED', getInternStatus(57));
        } finally {
            db()->execute_query("DELETE FROM intern_company_choices WHERE internid = 57");
        }
    }

    public function testTheSameCompanyTwiceOrANonPartnerIsRefused(): void
    {
        db()->query("INSERT INTO company (companyname, moa_on_file) VALUES ('Test No MOA Company', FALSE)");
        $noMoa = (string) db()->insert_id;
        $this->logIn('2226913', '1234');
        try {
            $this->henryChooses(['2', '2']);
            $this->assertStringContainsString('Choose a different company for each choice.', $this->request('GET', '/choose-company')['body']);

            $this->henryChooses([$noMoa]);
            $this->assertStringContainsString('Please choose companies from the list.', $this->request('GET', '/choose-company')['body']);

            $this->assertSame([], getCompanyChoices(57));
        } finally {
            db()->execute_query("DELETE FROM intern_company_choices WHERE internid = 57");
            db()->execute_query("DELETE FROM company WHERE companyid = ?", [$noMoa]);
        }
    }

    public function testAddingAPartnerAsYourOwnCompanyKeepsWhatWasTyped(): void
    {
        $this->logIn('2226913', '1234');
        $page = $this->request('GET', '/choose-company')['body'];

        $response = $this->request('POST', '/own-company', [
            'csrf_token' => $this->tokenFrom($page), 'name' => 'Accenture', 'address' => 'Typed address', 'email' => '',
        ]);

        $this->assertSame(400, $response['status']);
        $this->assertStringContainsString('This company is already on the list.', $response['body']);
        $this->assertStringContainsString('value="Typed address"', $response['body']);
        $this->assertSame('ENROLLED', getInternStatus(57));
    }

    public function testHowOjtWorksMarksTheStepTheInternIsOn(): void
    {
        $this->logIn('2226913', '1234');
        $page = $this->request('GET', '/how-ojt-works');

        $this->assertSame(200, $page['status']);
        $this->assertMatchesRegularExpression('/aria-current="step">\s*<div class="item-head">\s*<p><b>1\. Choose companies/', $page['body']);
    }
}
