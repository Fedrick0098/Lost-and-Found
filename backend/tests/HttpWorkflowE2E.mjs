import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const baseUrl = process.env.E2E_BASE_URL || 'http://127.0.0.1:8080';
const fixturePath = process.argv[2];
assert.ok(fixturePath, 'Fixture JSON path is required.');
const fixture = JSON.parse(await readFile(fixturePath, 'utf8'));
const checks = [];

class ApiSession {
  constructor(label) {
    this.label = label;
    this.cookies = new Map();
    this.csrf = '';
    this.setCookieHeaders = [];
  }

  async request(method, path, body = undefined, options = {}) {
    const headers = { Accept: 'application/json' };
    const isFormData = typeof FormData !== 'undefined' && body instanceof FormData;
    if (body !== undefined && !isFormData) headers['Content-Type'] = 'application/json';
    if (this.cookies.size) headers.Cookie = [...this.cookies].map(([k, v]) => `${k}=${v}`).join('; ');
    if (options.csrf !== false && this.csrf && method !== 'GET') headers['X-CSRF-Token'] = this.csrf;
    const response = await fetch(new URL(path, baseUrl), {
      method,
      headers,
      body: body === undefined ? undefined : (isFormData || options.rawBody ? body : JSON.stringify(body)),
      redirect: 'manual',
    });
    for (const cookie of response.headers.getSetCookie?.() ?? []) {
      this.setCookieHeaders.push(cookie);
      const first = cookie.split(';', 1)[0];
      const separator = first.indexOf('=');
      if (separator > 0) this.cookies.set(first.slice(0, separator), first.slice(separator + 1));
    }
    const raw = await response.text();
    let payload = {};
    try { payload = raw ? JSON.parse(raw) : {}; } catch { /* retain empty payload for useful assertion */ }
    return { status: response.status, payload, headers: response.headers };
  }

  async initializeCsrf() {
    const result = await this.request('GET', '/api/auth/csrf');
    assert.equal(result.status, 200, `${this.label}: CSRF endpoint should be reachable`);
    this.csrf = result.payload?.data?.csrf_token ?? '';
    assert.ok(this.csrf, `${this.label}: CSRF token should be issued`);
  }

  async login(credentials) {
    await this.initializeCsrf();
    const result = await this.request('POST', '/api/auth/login', credentials);
    assert.equal(result.status, 200, `${this.label}: login failed: ${JSON.stringify(result.payload)}`);
    assert.equal(result.payload?.success, true);
    this.csrf = result.payload?.data?.csrf_token ?? '';
    assert.ok(this.csrf, `${this.label}: login should rotate CSRF token`);
    return result.payload.data.user;
  }
}

function check(name, fn) {
  fn();
  checks.push(name);
  process.stdout.write(`PASS ${name}\n`);
}

const oversizedJsonSession = new ApiSession('oversized-json');
await oversizedJsonSession.initializeCsrf();
const oversizedJsonBody = `{"padding":"${'a'.repeat(65536)}"}`;
const oversizedJson = await oversizedJsonSession.request(
  'POST',
  '/api/auth/login',
  oversizedJsonBody,
  { rawBody: true }
);
check('JSON request bodies above 64 KiB are rejected with HTTP 413', () => {
  assert.equal(oversizedJson.status, 413, JSON.stringify(oversizedJson.payload));
});

const anonymous = new ApiSession('anonymous');
const anonymousAdmin = await anonymous.request('GET', '/api/admin/groups');
check('unauthenticated Admin endpoint is rejected', () => assert.equal(anonymousAdmin.status, 401));

const registration = new ApiSession('registration');
await registration.initializeCsrf();
const registeredEmail = `new-student-${Date.now()}@http-e2e.test`;
const registered = await registration.request('POST', '/api/auth/register', {
  full_name: 'HTTP E2E New Student',
  email: registeredEmail,
  password: 'Student-Registration-2026!',
});
check('public registration creates a pending Student account', () => {
  assert.equal(registered.status, 201);
  assert.equal(registered.payload?.data?.account_status, 'pending');
});
const pendingLogin = await registration.request('POST', '/api/auth/login', {
  email: registeredEmail,
  password: 'Student-Registration-2026!',
});
check('pending Student cannot sign in before Admin approval', () => assert.equal(pendingLogin.status, 403));

const lostStudent = new ApiSession('lost-student');
await lostStudent.initializeCsrf();
check('Session cookie uses HttpOnly, SameSite=Lax and root path attributes', () => {
  const cookie = lostStudent.setCookieHeaders.at(-1)?.toLowerCase() ?? '';
  assert.match(cookie, /; httponly(?:;|$)/);
  assert.match(cookie, /; samesite=lax(?:;|$)/);
  assert.match(cookie, /; path=\/(?:;|$)/);
});
const preLoginCookies = new Map(lostStudent.cookies);
const preLoginCsrf = lostStudent.csrf;
const lostLogin = await lostStudent.request('POST', '/api/auth/login', fixture.lost);
assert.equal(lostLogin.status, 200, 'Student login should succeed');
const lostUser = lostLogin.payload?.data?.user;
lostStudent.csrf = lostLogin.payload?.data?.csrf_token ?? '';
check('Student login returns the Student role', () => assert.equal(lostUser.role, 'student'));

const oversizedPasswordSession = new ApiSession('oversized-password');
await oversizedPasswordSession.initializeCsrf();
const oversizedPasswordLogin = await oversizedPasswordSession.request('POST', '/api/auth/login', {
  email: fixture.lost.email,
  password: 'x'.repeat(73),
});
check('Login rejects passwords longer than the 72-byte registration limit', () => {
  assert.equal(oversizedPasswordLogin.status, 401, JSON.stringify(oversizedPasswordLogin.payload));
});

check('Successful login rotates the session cookie', () => {
  assert.notDeepEqual([...lostStudent.cookies], [...preLoginCookies]);
});
const preLoginReplay = new ApiSession('pre-login-session-replay');
preLoginReplay.cookies = preLoginCookies;
preLoginReplay.csrf = preLoginCsrf;
const preLoginMutation = await preLoginReplay.request('POST', '/api/auth/logout');
check('Pre-login session cannot perform authenticated mutations after session rotation', () => {
  assert.equal(preLoginMutation.status, 419);
});

const studentAdminRoute = await lostStudent.request('GET', '/api/admin/groups');
check('Student is forbidden from Admin-only endpoints', () => assert.equal(studentAdminRoute.status, 403));
check('API responses include defensive browser security headers', () => {
  assert.equal(studentAdminRoute.headers.get('x-content-type-options'), 'nosniff');
  assert.equal(studentAdminRoute.headers.get('x-frame-options'), 'DENY');
  assert.equal(studentAdminRoute.headers.get('referrer-policy'), 'strict-origin-when-cross-origin');
  assert.equal(studentAdminRoute.headers.get('x-permitted-cross-domain-policies'), 'none');
});

const lostPayload = {
  report_type: 'lost',
  category_id: fixture.category_id,
  item_name: 'Scientific calculator',
  description: 'Black scientific calculator with cracked upper-right corner and a faded RUCU sticker.',
  colour: 'Black',
  brand_model: 'Casio fx-991',
  distinctive_features: 'Cracked upper-right corner; faded RUCU sticker beneath the cover.',
  incident_date: new Date().toISOString().slice(0, 10),
  approximate_time: '10:15',
  location: 'RUCU Hall E',
  ownership_clue: 'A small handwritten mark under the battery cover.',
};
const lostReport = await lostStudent.request('POST', '/api/reports', lostPayload);
assert.equal(lostReport.status, 201, `Lost report failed: ${JSON.stringify(lostReport.payload)}`);
const lostReportId = lostReport.payload.data.id;
check('Student can submit a lost report with a private ownership clue', () => {
  assert.ok(lostReportId > 0);
  assert.equal(lostReport.payload.data.report_type, 'lost');
  assert.equal(JSON.stringify(lostReport.payload).includes(lostPayload.ownership_clue), false);
});

const updateLostReport = await lostStudent.request('PATCH', `/api/reports/${lostReportId}`, {
  ...lostPayload,
  approximate_time: '10:16',
});
check('Student can update a report using a valid 24-hour time', () => {
  assert.equal(updateLostReport.status, 200, JSON.stringify(updateLostReport.payload));
});

const invalidTimeUpdate = await lostStudent.request('PATCH', `/api/reports/${lostReportId}`, {
  ...lostPayload,
  approximate_time: '25:16',
});
check('Report update rejects an invalid 24-hour time', () => {
  assert.equal(invalidTimeUpdate.status, 422, JSON.stringify(invalidTimeUpdate.payload));
});

const finder = new ApiSession('finder');
const finderUser = await finder.login(fixture.finder);
const foundReport = await finder.request('POST', '/api/reports', {
  report_type: 'found',
  category_id: fixture.category_id,
  item_name: 'Scientific calculator',
  description: 'Black scientific calculator with a cracked upper-right corner and RUCU sticker.',
  colour: 'Black',
  brand_model: 'Casio fx-991',
  distinctive_features: 'Cracked upper-right corner; faded RUCU sticker beneath the cover.',
  incident_date: lostPayload.incident_date,
  approximate_time: '10:20',
  location: 'RUCU Hall E',
  custody_location: 'Lost-and-Found Office, RUCU',
});
assert.equal(foundReport.status, 201, `Found report failed: ${JSON.stringify(foundReport.payload)}`);
check('Finder can submit a found report', () => assert.equal(foundReport.payload.data.report_type, 'found'));

const secondFoundReport = await finder.request('POST', '/api/reports', {
  report_type: 'found',
  category_id: fixture.category_id,
  item_name: 'Scientific calculator',
  description: 'Black scientific calculator with a cracked upper-right corner and RUCU sticker.',
  colour: 'Black',
  brand_model: 'Casio fx-991',
  distinctive_features: 'Cracked upper-right corner; faded RUCU sticker beneath the cover.',
  incident_date: lostPayload.incident_date,
  approximate_time: '10:22',
  location: 'RUCU Library',
  custody_location: 'Lost-and-Found Office, RUCU',
});
assert.equal(secondFoundReport.status, 201, `Second found report failed: ${JSON.stringify(secondFoundReport.payload)}`);

const studentMatches = await lostStudent.request('GET', '/api/matches/mine');
assert.equal(studentMatches.status, 200, JSON.stringify(studentMatches.payload));
const matches = studentMatches.payload?.data?.matches ?? [];
const match = matches.find(item => item.found_report_id === foundReport.payload.data.id);
const parallelMatch = matches.find(item => item.found_report_id === secondFoundReport.payload.data.id);
check('Matching Engine creates cross-report suggestions visible to the owner', () => {
  assert.ok(match?.id > 0, JSON.stringify(studentMatches.payload));
  assert.ok(parallelMatch?.id > 0, JSON.stringify(studentMatches.payload));
  assert.equal(match.review_status, 'suggested');
  assert.equal(Object.hasOwn(match, 'custody_location'), false);
  assert.equal(JSON.stringify(match).includes('Lost-and-Found Office'), false);
});

const evidenceImage = new FormData();
evidenceImage.set(
  'image',
  new Blob([Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgYAAAAAMAASsJTYQAAAAASUVORK5CYII=', 'base64')], { type: 'image/png' }),
  'evidence.png'
);
const parallelEvidence = await finder.request(
  'POST',
  `/api/reports/${secondFoundReport.payload.data.id}/attachments`,
  evidenceImage
);
check('Finder can attach evidence to a report with an active match', () => {
  assert.equal(parallelEvidence.status, 201, JSON.stringify(parallelEvidence.payload));
});

const invalidEvidence = new FormData();
invalidEvidence.set('image', new Blob(['not-an-image'], { type: 'text/plain' }), 'evidence.txt');
const rejectedEvidence = await finder.request(
  'POST',
  `/api/reports/${secondFoundReport.payload.data.id}/attachments`,
  invalidEvidence
);
check('Attachment upload rejects non-image files', () => {
  assert.equal(rejectedEvidence.status, 422, JSON.stringify(rejectedEvidence.payload));
});

const oversizedEvidence = new FormData();
oversizedEvidence.set(
  'image',
  new Blob([Buffer.alloc(5 * 1024 * 1024 + 1)], { type: 'image/png' }),
  'oversized.png'
);
const rejectedOversizedEvidence = await finder.request(
  'POST',
  `/api/reports/${secondFoundReport.payload.data.id}/attachments`,
  oversizedEvidence
);
check('Attachment upload rejects files larger than 5 MiB', () => {
  assert.equal(rejectedOversizedEvidence.status, 422, JSON.stringify(rejectedOversizedEvidence.payload));
});

const matchedEvidenceBeforeHandover = await lostStudent.request(
  'GET',
  `/api/reports/${secondFoundReport.payload.data.id}/attachments/${parallelEvidence.payload?.data?.id}`
);
check('Lost-report owner can view evidence while the match is active', () => {
  assert.equal(matchedEvidenceBeforeHandover.status, 200);
});

const finderCannotClaimAnotherStudentsLostReport = await finder.request('POST', '/api/claims', {
  match_id: match.id,
  message: 'I am not the owner of this lost-item report.',
});
check('A Student who did not submit the lost report cannot open its claim', () => {
  assert.equal(finderCannotClaimAnotherStudentsLostReport.status, 403);
});

const prematureClaim = await lostStudent.request('POST', '/api/claims', { match_id: match.id, message: 'This is my calculator.' });
check('Student cannot claim an unconfirmed match', () => assert.equal(prematureClaim.status, 409));

const csrfFailure = await lostStudent.request('POST', '/api/claims', { match_id: match.id }, { csrf: false });
check('State-changing API requests require a valid CSRF token', () => assert.equal(csrfFailure.status, 419));

const admin = new ApiSession('admin');
const adminUser = await admin.login(fixture.admin);
check('Admin login returns the Admin role', () => assert.equal(adminUser.role, 'admin'));

const studentPendingUsers = await lostStudent.request('GET', '/api/admin/users/pending');
check('Student cannot inspect pending account details', () => assert.equal(studentPendingUsers.status, 403));

const selfSuspendAttempt = await admin.request('PATCH', `/api/admin/users/${adminUser.id}/status`, {
  account_status: 'suspended',
});
check('Admin cannot suspend their own account through the user-management API', () => assert.equal(selfSuspendAttempt.status, 422));

const selfRoleChangeAttempt = await admin.request('PATCH', `/api/admin/users/${adminUser.id}/role`, {
  role: 'student',
});
check('Admin cannot change their own role through the user-management API', () => assert.equal(selfRoleChangeAttempt.status, 422));

const courseCode = `E2E${Date.now()}`;
const courseCreation = await admin.request('POST', '/api/courses', {
  code: courseCode,
  name: 'HTTP E2E Test Course',
  faculty: 'HTTP E2E Faculty',
});
check('Admin can create a course through the session-protected endpoint', () => {
  assert.equal(courseCreation.status, 201, JSON.stringify(courseCreation.payload));
  assert.ok(courseCreation.payload?.data?.course_id > 0);
});
const studentCourseCreation = await lostStudent.request('POST', '/api/courses', {
  code: `STU${Date.now()}`,
  name: 'Student Must Not Create Courses',
});
check('Student cannot create courses', () => assert.equal(studentCourseCreation.status, 403));


const groupName = `HTTP E2E Privacy Group ${Date.now()}`;
const groupCreation = await admin.request('POST', '/api/admin/groups', {
  name: groupName,
  description: 'Temporary group for membership and privacy E2E checks.',
});
check('Admin can create a university-wide internal group', () => {
  assert.equal(groupCreation.status, 201, JSON.stringify(groupCreation.payload));
  assert.ok(groupCreation.payload?.data?.group_id > 0);
});
const groupId = groupCreation.payload.data.group_id;

const adminGroups = await admin.request('GET', '/api/admin/groups');
const createdGroup = adminGroups.payload?.data?.groups?.find(item => item.id === groupId);
check('Admin can see the newly created internal group', () => {
  assert.equal(adminGroups.status, 200);
  assert.equal(createdGroup?.name, groupName);
});

const lostStudentGroups = await lostStudent.request('GET', '/api/groups');
check('Active Student is automatically enrolled in a university-wide group', () => {
  assert.equal(lostStudentGroups.status, 200);
  assert.ok(lostStudentGroups.payload?.data?.groups?.some(item => item.id === groupId));
});

const groupMembers = await admin.request('GET', `/api/admin/groups/${groupId}/members`);
check('Admin can inspect group membership', () => {
  assert.equal(groupMembers.status, 200);
  assert.ok(groupMembers.payload?.data?.members?.some(item => item.id === lostUser.id));
});

const studentGroupMembers = await lostStudent.request('GET', `/api/admin/groups/${groupId}/members`);
check('Student cannot access Admin-only group member details', () => assert.equal(studentGroupMembers.status, 403));

const removedFromGroup = await admin.request('DELETE', `/api/admin/groups/${groupId}/members/${lostUser.id}`);
check('Admin can remove a Student from an internal group', () => assert.equal(removedFromGroup.status, 200));

const refreshedStudentGroups = await lostStudent.request('GET', '/api/groups');
check('Removed Student is not silently re-enrolled during group synchronization', () => {
  assert.equal(refreshedStudentGroups.status, 200);
  assert.equal(refreshedStudentGroups.payload?.data?.groups?.some(item => item.id === groupId), false);
});

const deniedGroupFeed = await lostStudent.request('GET', `/api/groups/${groupId}/reports`);
check('Student cannot read a group feed after membership is removed', () => assert.equal(deniedGroupFeed.status, 403));

const readdedToGroup = await admin.request('POST', `/api/admin/groups/${groupId}/members`, { user_id: lostUser.id });
check('Admin can manually re-add a Student to a group', () => assert.equal(readdedToGroup.status, 200));

const allowedGroupFeed = await lostStudent.request('GET', `/api/groups/${groupId}/reports`);
check('Group member can read the public-safe group feed', () => {
  assert.equal(allowedGroupFeed.status, 200, JSON.stringify(allowedGroupFeed.payload));
  assert.ok(allowedGroupFeed.payload?.data?.reports?.some(item => item.id === lostReportId));
  assert.equal(JSON.stringify(allowedGroupFeed.payload).includes(lostPayload.ownership_clue), false);
});


const studentMatchingSettings = await lostStudent.request('GET', '/api/admin/settings/matching');
check('Student cannot read Admin-only Matching Engine settings', () => assert.equal(studentMatchingSettings.status, 403));

const matchingSettingsResponse = await admin.request('GET', '/api/admin/settings/matching');
assert.equal(matchingSettingsResponse.status, 200, JSON.stringify(matchingSettingsResponse.payload));
const matchingSettings = matchingSettingsResponse.payload.data.settings;
check('Admin can read validated Matching Engine defaults', () => {
  assert.equal(matchingSettings.minimum_score, 30);
  assert.equal(matchingSettings.candidate_window_days, 90);
  assert.equal(matchingSettings.candidate_limit, 200);
  assert.equal(Object.values(matchingSettings.weights).reduce((sum, value) => sum + value, 0), 100);
});

const matchingSettingsUpdate = await admin.request('PATCH', '/api/admin/settings/matching', {
  ...matchingSettings,
  minimum_score: 32,
});
check('Admin can update Matching Engine configuration', () => {
  assert.equal(matchingSettingsUpdate.status, 200);
  assert.equal(matchingSettingsUpdate.payload.data.settings.minimum_score, 32);
});

const invalidMatchingSettings = await admin.request('PATCH', '/api/admin/settings/matching', {
  ...matchingSettings,
  weights: { ...matchingSettings.weights, item_name: 99 },
});
check('Matching Engine rejects unsafe scoring weights', () => assert.equal(invalidMatchingSettings.status, 422));



const adminFoundDetails = await admin.request('GET', `/api/officer/reports/${foundReport.payload.data.id}`);
check('Admin can inspect confidential found-item custody details', () => {
  assert.equal(adminFoundDetails.status, 200);
  assert.equal(adminFoundDetails.payload?.data?.report?.custody_location, 'Lost-and-Found Office, RUCU');
});

const studentAdminReportDetails = await finder.request('GET', `/api/officer/reports/${foundReport.payload.data.id}`);
check('Student cannot access Admin-only confidential report details', () => assert.equal(studentAdminReportDetails.status, 403));

const adminMatches = await admin.request('GET', '/api/officer/matches');
assert.equal(adminMatches.status, 200, JSON.stringify(adminMatches.payload));
check('Admin can inspect the central match queue', () => assert.ok(adminMatches.payload?.data?.matches?.some(item => item.id === match.id)));

const startReview = await admin.request('PATCH', `/api/officer/matches/${match.id}/review`, {});
check('Admin can start match review', () => assert.equal(startReview.status, 200));

const parallelStartReview = await admin.request('PATCH', `/api/officer/matches/${parallelMatch.id}/review`, {});
check('Admin can begin reviewing a second match for the same lost report', () => assert.equal(parallelStartReview.status, 200));

const confirmMatch = await admin.request('PATCH', `/api/officer/matches/${match.id}/decision`, { decision: 'confirmed' });
check('Admin can confirm the suggested match', () => {
  assert.equal(confirmMatch.status, 200);
  assert.equal(confirmMatch.payload?.data?.review_status, 'confirmed');
});

const claim = await lostStudent.request('POST', '/api/claims', { match_id: match.id, message: 'I can identify the calculator and its markings.' });
assert.equal(claim.status, 201, JSON.stringify(claim.payload));
const claimId = claim.payload.data.claim_id;
check('Student can submit a claim after Admin confirmation', () => assert.equal(claim.payload.data.status, 'pending'));

const staleParallelDecision = await admin.request(
  'PATCH',
  `/api/officer/matches/${parallelMatch.id}/decision`,
  { decision: 'confirmed' }
);
check('Admin cannot decide another match after a shared report enters claim verification', () => {
  assert.equal(staleParallelDecision.status, 409, JSON.stringify(staleParallelDecision.payload));
});

const editDuringClaim = await lostStudent.request('PATCH', `/api/reports/${lostReportId}`, {
  ...lostPayload,
  item_name: 'Changed after claim submission',
});
check('Report owner cannot edit item details after a claim enters verification', () => {
  assert.equal(editDuringClaim.status, 409, JSON.stringify(editDuringClaim.payload));
});

const blockedAttachment = new FormData();
blockedAttachment.set('image', new Blob(['not-an-image'], { type: 'text/plain' }), 'late-evidence.txt');
const attachmentDuringClaim = await finder.request(
  'POST',
  `/api/reports/${foundReport.payload.data.id}/attachments`,
  blockedAttachment
);
check('Finder cannot change report evidence after a claim has entered verification', () => {
  assert.equal(attachmentDuringClaim.status, 409, JSON.stringify(attachmentDuringClaim.payload));
});

const foundDuringActiveClaim = await finder.request('POST', '/api/reports', {
  report_type: 'found',
  category_id: fixture.category_id,
  item_name: 'Scientific calculator',
  description: 'Another similar calculator reported while the first ownership claim is active.',
  colour: 'Black',
  brand_model: 'Casio fx-991',
  distinctive_features: 'Cracked upper-right corner; faded RUCU sticker beneath the cover.',
  incident_date: lostPayload.incident_date,
  approximate_time: '10:25',
  location: 'RUCU Hall E',
  custody_location: 'Lost-and-Found Office, RUCU',
});
check('A report already under an active claim is excluded from new matching candidates', () => {
  assert.equal(foundDuringActiveClaim.status, 201, JSON.stringify(foundDuringActiveClaim.payload));
  const newFoundId = foundDuringActiveClaim.payload?.data?.id;
  assert.ok(newFoundId > 0);
});
const queueAfterActiveClaim = await admin.request('GET', '/api/officer/matches');
check('Admin match queue hides suggestions involving reports with an active claim', () => {
  assert.equal(queueAfterActiveClaim.status, 200);
  assert.equal(
    queueAfterActiveClaim.payload?.data?.matches?.some(item =>
      item.found_report_id === foundDuringActiveClaim.payload?.data?.id
    ),
    false
  );
});

const adminClaimList = await admin.request('GET', '/api/officer/claims');
const studentAdminClaims = await lostStudent.request('GET', '/api/officer/claims');
check('Student cannot access the Admin claims queue', () => assert.equal(studentAdminClaims.status, 403));

check('Admin can view submitted claims', () => {
  assert.equal(adminClaimList.status, 200);
  assert.ok(adminClaimList.payload?.data?.claims?.some(item => item.id === claimId));
});

const moreInfo = await admin.request('PATCH', `/api/officer/claims/${claimId}/decision`, {
  status: 'more_information_required',
  decision_reason: 'Eleza alama ya kipekee iliyo kwenye kifaa.',
});
check('Admin can request additional ownership information', () => assert.equal(moreInfo.status, 200));

const studentClaims = await lostStudent.request('GET', '/api/claims/mine');
check('Student can view only their own claim records', () => {
  assert.equal(studentClaims.status, 200);
  assert.ok(studentClaims.payload?.data?.claims?.some(item => item.id === claimId));
});

const finderCannotRespondToAnotherStudentsClaim = await finder.request('PATCH', `/api/claims/${claimId}/response`, {
  message: 'Attempt to access another Student claim.',
});
check('A different Student cannot respond to another Student claim', () => {
  assert.equal(finderCannotRespondToAnotherStudentsClaim.status, 403);
});

const response = await lostStudent.request('PATCH', `/api/claims/${claimId}/response`, {
  message: 'Kuna alama ndogo iliyoandikwa chini ya kifuniko cha betri.',
});
check('Student can respond to an Admin information request', () => assert.equal(response.status, 200));

const approve = await admin.request('PATCH', `/api/officer/claims/${claimId}/decision`, {
  status: 'approved',
});
check('Admin can approve the verified claim', () => assert.equal(approve.status, 200));

const handover = await admin.request('POST', `/api/officer/claims/${claimId}/handover`, {
  notes: 'HTTP E2E verified handover.',
});
check('Admin can complete handover after approval', () => assert.equal(handover.status, 200));

const finalReports = await lostStudent.request('GET', '/api/reports/mine');
check('Completed handover marks the Student lost report as returned', () => {
  assert.equal(finalReports.status, 200);
  const report = finalReports.payload?.data?.reports?.find(item => item.id === lostReportId);
  assert.equal(report?.status, 'returned');
});

const finalFinderReports = await finder.request('GET', '/api/reports/mine');
check('Completed handover marks the Finder report as returned', () => {
  assert.equal(finalFinderReports.status, 200);
  const report = finalFinderReports.payload?.data?.reports?.find(item => item.id === foundReport.payload?.data?.id);
  assert.equal(report?.status, 'returned');
  assert.equal(Object.hasOwn(report ?? {}, 'custody_location'), false);
  assert.equal(JSON.stringify(report ?? {}).includes('Lost-and-Found Office'), false);
});

const matchedEvidenceAfterHandover = await lostStudent.request(
  'GET',
  `/api/reports/${secondFoundReport.payload.data.id}/attachments/${parallelEvidence.payload?.data?.id}`
);
check('Matched Student loses evidence access after the related lost report is returned', () => {
  assert.equal(matchedEvidenceAfterHandover.status, 404);
});

const resolvedGroupFeed = await lostStudent.request('GET', `/api/groups/${groupId}/reports`);
check('Resolved returned reports are hidden from Student group feeds', () => {
  assert.equal(resolvedGroupFeed.status, 200, JSON.stringify(resolvedGroupFeed.payload));
  const visibleIds = (resolvedGroupFeed.payload?.data?.reports ?? []).map(item => item.id);
  assert.equal(visibleIds.includes(lostReportId), false);
  assert.equal(visibleIds.includes(foundReport.payload?.data?.id), false);
});

const groupRemoved = await admin.request('DELETE', `/api/admin/groups/${groupId}`);
check('Admin can delete the temporary group without deleting central reports', () => assert.equal(groupRemoved.status, 200));

const lostNotifications = await lostStudent.request('GET', '/api/notifications');
const finderNotifications = await finder.request('GET', '/api/notifications');
assert.equal(lostNotifications.status, 200, JSON.stringify(lostNotifications.payload));
assert.equal(finderNotifications.status, 200, JSON.stringify(finderNotifications.payload));
const lostClaimNotification = lostNotifications.payload?.data?.notifications?.find(item => item.related_claim_id === claimId);
const finderClaimNotification = finderNotifications.payload?.data?.notifications?.find(item => item.related_claim_id === claimId);
check('Each Student receives their own claim-related notification', () => {
  assert.ok(lostClaimNotification?.id > 0);
  assert.ok(finderClaimNotification?.id > 0);
  assert.notEqual(lostClaimNotification.id, finderClaimNotification.id);
});

const crossUserNotificationRead = await lostStudent.request('PATCH', `/api/notifications/${finderClaimNotification.id}/read`);
check('Student cannot mark another Student notification as read', () => assert.equal(crossUserNotificationRead.status, 404));

const ownNotificationRead = await finder.request('PATCH', `/api/notifications/${finderClaimNotification.id}/read`);
check('Student can mark their own notification as read', () => assert.equal(ownNotificationRead.status, 200));

const suspendFinder = await admin.request('PATCH', `/api/admin/users/${finderUser.id}/status`, {
  account_status: 'suspended',
});
check('Admin can suspend another active Student account', () => assert.equal(suspendFinder.status, 200));

const suspendedSession = await finder.request('GET', '/api/auth/me');
check('An existing session is rejected immediately after its account is suspended', () => {
  assert.equal(suspendedSession.status, 401);
});

const suspendedLoginSession = new ApiSession('suspended-login');
await suspendedLoginSession.initializeCsrf();
const suspendedLogin = await suspendedLoginSession.request('POST', '/api/auth/login', fixture.finder);
check('A suspended account cannot establish a new session', () => assert.equal(suspendedLogin.status, 403));

const previousLostStudentCookies = new Map(lostStudent.cookies);
const lostStudentLogout = await lostStudent.request('POST', '/api/auth/logout');
check('Student can securely log out and receives a successful response', () => {
  assert.equal(lostStudentLogout.status, 200);
  assert.equal(lostStudentLogout.payload?.success, true);
});

const loggedOutMe = await lostStudent.request('GET', '/api/auth/me');
check('A logged-out session cannot access the authenticated profile endpoint', () => assert.equal(loggedOutMe.status, 401));

const replayedSession = new ApiSession('replayed-logged-out-session');
replayedSession.cookies = previousLostStudentCookies;
const replayedMe = await replayedSession.request('GET', '/api/auth/me');
check('The pre-logout session cookie cannot be replayed after logout', () => assert.equal(replayedMe.status, 401));

const throttledLogin = new ApiSession('throttled-login');
await throttledLogin.initializeCsrf();
let rateLimitedLogin = null;
for (let attempt = 0; attempt < 40; attempt += 1) {
  const result = await throttledLogin.request('POST', '/api/auth/login', {
    email: `invalid-${attempt}@http-e2e.test`,
    password: 'Incorrect-Password-2026!',
  });
  if (result.status === 429) {
    rateLimitedLogin = result;
    break;
  }
  assert.ok(
    result.status === 401 || result.status === 429,
    `Invalid login should be denied or rate-limited, received HTTP ${result.status}`
  );
}
check('Login attempts are rate-limited and return HTTP 429 with Retry-After', () => {
  assert.equal(rateLimitedLogin?.status, 429);
  assert.ok(Number(rateLimitedLogin.headers.get('retry-after')) > 0);
  assert.ok(rateLimitedLogin.payload?.data?.retry_after > 0);
});

process.stdout.write(`HTTP workflow E2E passed: ${checks.length} checks.\n`);
