(() => {
  'use strict';

  const app = document.getElementById('app');
  const toastRegion = document.getElementById('toast-region');
  const state = { user: null, csrf: null, tab: 'overview', cache: {} };
  const savedTheme = ['light', 'dark', 'campus'].includes(localStorage.getItem('rucu-theme')) ? localStorage.getItem('rucu-theme') : 'light';
  document.body.dataset.theme = savedTheme;
  const roleNames = { student: 'Mwanafunzi / Mwanachuo', officer: 'Msimamizi wa Mfumo', admin: 'Msimamizi wa Mfumo' };
  const statusNames = {
    submitted: 'Imepokelewa', under_review: 'Inakaguliwa', possible_match: 'Ina match',
    claim_pending: 'Claim inakaguliwa', verification_required: 'Uhakiki unahitajika',
    approved_for_handover: 'Imekubaliwa kukabidhiwa', returned: 'Imekabidhiwa',
    rejected: 'Imekataliwa', archived: 'Imehifadhiwa',
    suggested: 'Pendekezo jipya', officer_review: 'Inasubiri Msimamizi',
    dismissed: 'Imekataliwa', claim_opened: 'Claim imefunguliwa', confirmed: 'Imethibitishwa',
    pending: 'Inasubiri', more_information_required: 'Taarifa zaidi zinahitajika',
    approved: 'Imeidhinishwa', active: 'Hai', suspended: 'Imesimamishwa'
  };
  const statusClass = (value) => ['returned', 'approved', 'active', 'confirmed'].includes(value)
    ? 'good' : ['rejected', 'dismissed', 'suspended'].includes(value) ? 'bad' : 'wait';

  // Bilingual interface: Kiswahili is the default; language choice persists locally.
  const swahiliToEnglish = {
    'Mwanafunzi / Mwanachuo':'Student', 'Msimamizi wa Mfumo':'System Administrator',
    'Imepokelewa':'Submitted', 'Inakaguliwa':'Under review', 'Ina match':'Possible match',
    'Claim inakaguliwa':'Claim under review', 'Uhakiki unahitajika':'Verification required',
    'Imekubaliwa kukabidhiwa':'Approved for handover', 'Imekabidhiwa':'Handed over',
    'Imekataliwa':'Rejected', 'Imehifadhiwa':'Archived', 'Pendekezo jipya':'New suggestion',
    'Inasubiri Msimamizi':'Awaiting administrator', 'Claim imefunguliwa':'Claim opened',
    'Imethibitishwa':'Confirmed', 'Inasubiri':'Pending', 'Taarifa zaidi zinahitajika':'More information required',
    'Imeidhinishwa':'Approved', 'Hai':'Active', 'Imesimamishwa':'Suspended',
    'Imeshindikana kupata CSRF token.':'Could not obtain the CSRF token.',
    'Imeshindikana kuwasiliana na server. Hakikisha API imewashwa.':'Could not contact the server. Make sure the API is running.',
    'Server imerudisha majibu yasiyo sahihi.':'The server returned an invalid response.',
    'Ombi halikukamilika.':'The request could not be completed.',
    'Server imerudisha majibu yasiyo sahihi wakati wa kupakia picha.':'The server returned an invalid response while uploading the image.',
    'Picha haikupakiwa.':'The image could not be uploaded.',
    'Chuja aina ya ripoti':'Filter by report type', 'Tafuta kwa jina, reference, maelezo au eneo...':'Search by name, reference, description or location...',
    'Chuja taarifa':'Filter reports', 'Hali zote':'All statuses',
    'Hakuna taarifa inayolingana na utafutaji wako.':'No reports match your search.',
    'Inapakia taarifa...':'Loading information...', 'Haijulikani':'Unknown',
    'Badili theme':'Change theme', 'Mwangaza':'Light', 'Usiku':'Dark',
    'Huduma rasmi ya RUCU':'Official RUCU service', 'Kitu kimepotea?':'Lost something?',
    'Tukitafute pamoja.':'Let us find it together.',
    'Sehemu moja ya kuripoti vitu vilivyopotea au kupatikana chuoni, kufuatilia taarifa na kurejesha mali kwa njia salama na yenye uwazi.':'One place to report items lost or found on campus, track reports and safely recover property.',
    'Ingia':'Log in', 'Fungua akaunti':'Create account', 'Jisajili':'Register',
    'Anza kutumia mfumo':'Get started', 'Ingia kwenye akaunti':'Log in to your account',
    'Kwa wanachuo na watumishi wa RUCU.':'For RUCU students and staff.',
    'Poteza. Ripoti. Linganisha. Rejesha.':'Lose it. Report it. Match it. Return it.',
    'Jinsi inavyofanya kazi':'How it works',
    'Kurudisha kilichopotea, hatua kwa hatua.':'Recovering lost property, step by step.',
    'Mfumo unaunganisha ripoti, mapendekezo ya vitu vinavyofanana na uhakiki wa Msimamizi katika sehemu moja.':'The platform brings reports, possible matches and administrator verification together in one place.',
    'Toa taarifa':'Submit a report',
    'Ripoti kitu ulichopoteza au ulichokipata kwa maelezo yanayosaidia kukitambua.':'Report an item you lost or found with details that help identify it.',
    'Pata ulinganifu':'Find matches',
    'Angalia mapendekezo ya vitu vinavyoweza kufanana na taarifa yako.':'Review items that may match your report.',
    'Hakiki na rejesha':'Verify and return',
    'Msimamizi huthibitisha umiliki kabla ya kitu kukabidhiwa kwa mhusika.':'An administrator verifies ownership before an item is handed over.',
    'Picha ya mfano wa mazingira ya chuo kikuu':'Sample university campus image',
    'Kitu kimepotea? Tusaidie kukipata.':'Lost something? Let us help you find it.',
    'Mfumo mmoja wa RUCU wa kuripoti vitu vilivyopotea au kupatikana, kufuatilia taarifa na kuthibitisha umiliki kwa usalama.':'RUCU platform for reporting lost or found items, tracking reports and securely verifying ownership.',
    'Ripoti na fuatilia kwa reference number.':'Report and track using a reference number.',
    'Pata taarifa za vitu vinavyoweza kufanana.':'Receive possible item-match updates.',
    'Uhakiki wa umiliki unasimamiwa na msimamizi.':'Ownership verification is handled by an administrator.',
    'Karibu kwenye mfumo':'Welcome to the platform',
    'Ingia au fungua akaunti ya mwanachuo.':'Log in or create a student account.',
    'Jina kamili':'Full name', 'Namba ya simu (hiari)':'Phone number (optional)',
    'Chagua course (hiari kwa sasa)':'Choose a course (optional for now)',
    'Chagua course (hiari)':'Choose a course (optional)',
    'Matangazo ya course yako yataonekana hapa baada ya kuchagua course.':'Announcements for your course will appear here after you select a course.',
    'Barua pepe':'Email address', 'Nenosiri':'Password', 'Tuma usajili':'Submit registration',
    'Akaunti mpya itasubiri kuidhinishwa na msimamizi.':'New accounts must be approved by an administrator.',
    'Akaunti zilizosajiliwa zinahitaji kuidhinishwa kabla ya kuingia.':'Registered accounts must be approved before logging in.',
    'Menyu':'Menu', 'Toka':'Log out', 'Menyu kuu':'Main menu',
    'Taarifa za siri za umiliki hazionekani kwa watumiaji wa kawaida. Msimamizi ndiye anayezihakiki.':'Confidential ownership clues are hidden from regular users. Only an administrator can review them.',
    'Mfumo wa vitu vilivyopotea na kupatikana':'Lost and Found Management System',
    'Mfumo wa usimamizi wa vitu':'Item management system',
    'Muhtasari':'Overview', 'Ripoti zote':'All reports', 'Ulinganishaji':'Matching',
    'Uhakiki wa madai':'Claim verification', 'Akaunti zinazosubiri':'Pending accounts',
    'Groups za mfumo':'Platform groups', 'Mipangilio ya matching':'Matching settings',
    'Usambazaji WhatsApp':'WhatsApp sharing', 'Matangazo':'Announcements',
    'Historia ya usimamizi':'Administration history', 'Taarifa':'Notifications',
    'Ripoti zangu':'My reports', 'Ripoti kitu':'Report an item',
    'Possible matches':'Possible matches', 'Groups za chuo':'Campus groups',
    'Claims zangu':'My claims', 'Habari, ':'Hello, ',
    'Huu ni muhtasari wa taarifa zako za Lost & Found.':'Here is an overview of your Lost & Found activity.',
    'Ripoti zako':'Your reports', 'Claims zako':'Your claims',
    'Hazijasomwa':'Unread', 'Ripoti za hivi karibuni':'Recent reports',
    'Taarifa ulizowasilisha':'Reports you submitted', 'Ona zote':'View all',
    'Bado huna ripoti':'You have no reports yet',
    'Ukiripoti kitu kilichopotea au kupatikana, kitaonekana hapa.':'Items you report as lost or found will appear here.',
    'Fuatilia na tafuta taarifa ulizowasilisha.':'Track and search the reports you submitted.',
    'Hakuna ripoti bado':'No reports yet',
    'Anza kwa kutuma taarifa ya kitu kilichopotea au kupatikana.':'Start by reporting an item you lost or found.',
    'Tengeneza ripoti':'Create a report',
    'Vitu vinavyoweza kufanana':'Possible matching items',
    'Mapendekezo ya vitu vilivyopatikana yanayoweza kuhusiana na ripoti zako.':'Found items that may be related to your reports.',
    'Alama ya kufanana ni pendekezo tu, si uthibitisho wa umiliki. Msimamizi atahakiki claim yako.':'A match score is only a suggestion, not proof of ownership. An administrator will review your claim.',
    'Hakuna match kwa sasa':'No matches yet',
    'Mfumo utakuonyesha mapendekezo pale taarifa zinazofanana zitakapopatikana.':'Possible matches will appear here when similar reports are found.',
    'Fuatilia maombi yako ya kuthibitisha umiliki.':'Track your ownership claims.',
    'Bado huna claim':'You have no claims yet',
    'Ukiwa na possible match, unaweza kuwasilisha claim kwa msimamizi.':'When you find a possible match, you can submit a claim to the administrator.',
    'Imeshindikana kupakia':'Unable to load',
    'Jaribu tena':'Try again', 'Ona taarifa':'View details',
    'Taarifa ya kitu kilichoripotiwa':'Reported item image',
    'Kimepotea':'Lost', 'Kimepatikana':'Found',
    'Chuo kizima':'Entire university', 'Fungua':'Open', 'Wanachama':'Members',
    'taarifa':'reports', 'wanachama':'members',
    'Hakuna mwanafunzi mwingine anayepatikana kwa group hili.':'No other students are available for this group.',
    'Hakuna wanachama':'No members', 'Ongeza mwanafunzi kupitia sehemu iliyo juu.':'Add a student using the section above.',
    'Taarifa za lost and found zinazosambazwa kwenye makundi yako.':'Lost and found reports shared in your groups.',
    'Rudi kwenye groups':'Back to groups',
    'Taarifa hizi ni za kuonekana kwa wanachama. Siri za umiliki na maelezo ya ndani ya uhakiki hayajumuishwi.':'These details are visible to group members. Ownership clues and internal verification notes are excluded.',
    'Ripoti mpya zikishawasilishwa zitaonekana hapa.':'New reports will appear here when submitted.',
    'Haya ni makundi ya ndani ya mfumo, si WhatsApp groups.':'These are internal platform groups, not WhatsApp groups.',
    'Tengeneza group jipya':'Create a new group', 'Jina la group':'Group name',
    'Walengwa':'Audience', 'Maelezo (hiari)':'Description (optional)',
    'Tengeneza group':'Create group', 'Groups zilizopo':'Existing groups',
    'Usimamizi wa Groups za Mfumo':'Centralized Groups Management',
    'Futa group':'Delete group', 'Hakuna taarifa bado':'No information yet',
    'Andika jina la group.':'Enter a group name.', 'Chagua mwanafunzi kwanza.':'Select a student first.',
    'Mwanafunzi ameongezwa kwenye group.':'Student added to the group.',
    'Mwanafunzi ameondolewa kwenye group.':'Student removed from the group.',
    'Group la mfumo limeundwa.':'Platform group created.',
    'Group limefutwa.':'Group deleted.', 'Una uhakika':'Are you sure?',
    'Ujumbe umenakiliwa. Unaweza kuupaste WhatsApp.':'Message copied. You can paste it into WhatsApp.',
    'Shiriki WhatsApp':'Share on WhatsApp', 'Developed by Dream in Binary':'Developed by Dream in Binary',
    'Badili lugha':'Change language', 'Chagua lugha':'Choose language',
    'Kiingereza':'English', 'Kiswahili':'Swahili',
    'Aina ya akaunti haitambuliki.':'Account type is not recognized.',
    'Umetoka kwenye akaunti.':'You have logged out.',
    'Unataka kuwasilisha claim kwa match hii? Msimamizi atahakikisha umiliki wako.':'Do you want to submit a claim for this match? An administrator will verify your ownership.',
    'Claim imetumwa kwa msimamizi.':'Claim submitted to the administrator.',
    'Jibu lako limetumwa kwa Msimamizi.':'Your response has been sent to the administrator.',
    'Ujumbe wa ripoti uko tayari. ':'Your report message is ready. ',
    'Picha zimechaguliwa.':'images selected.',
    'Umechagua picha zaidi ya 3. Tafadhali chagua zisizozidi 3.':'You selected more than 3 images. Please select no more than 3.',
    'Picha hazipatikani kwa sasa.':'Images are not available right now.',
    'Taarifa za hivi karibuni':'Recent updates',
    'Tafuta taarifa':'Search reports', 'Hali':'Status', 'Aina':'Type',
    'Reference number':'Reference number', 'Eneo':'Location', 'Maelezo':'Description',
    'Tarehe':'Date', 'Muda':'Time', 'Rangi':'Colour', 'Chapa / Model':'Brand / Model',
    'Sifa za kipekee':'Distinctive features', 'Mahali pa kuhifadhi':'Custody location',
    'Hifadhi mipangilio':'Save settings',
    'Tengeneza na simamia communication groups za ndani ya RUCU Lost & Found.':'Create and manage internal RUCU Lost & Found communication groups.',
    'Wanachuo wa BCS':'BCS students', 'Mfano: BCS':'Example: BCS',
    'Msimamizi ataweka groups kulingana na course yako.':'An administrator will assign groups based on your course.'
  };
  const englishToSwahili = Object.fromEntries(Object.entries(swahiliToEnglish).map(([sw, en]) => [en, sw]));
  const translationMaps = {
    en: Object.entries(swahiliToEnglish).sort((a, b) => b[0].length - a[0].length),
    sw: Object.entries(englishToSwahili).sort((a, b) => b[0].length - a[0].length)
  };
  let currentLanguage = localStorage.getItem('rucu-language') === 'en' ? 'en' : 'sw';

  function translateValue(value) {
    let result = String(value);
    for (const [source, target] of translationMaps[currentLanguage]) {
      if (result.includes(source)) result = result.split(source).join(target);
    }
    return result;
  }

  function translateInterface(root = app) {
    if (!root || root.closest?.('[data-no-translate]') || root.matches?.('[data-no-translate]')) return;
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    let node;
    while ((node = walker.nextNode())) {
      if (!node.nodeValue || !node.nodeValue.trim()
        || node.parentElement?.closest('[data-no-translate]')) continue;
      const translated = translateValue(node.nodeValue);
      if (translated !== node.nodeValue) node.nodeValue = translated;
    }
    const attributes = ['placeholder', 'aria-label', 'title', 'alt'];
    root.querySelectorAll('*').forEach((element) => {
      if (element.closest('[data-no-translate]')) return;
      attributes.forEach((attribute) => {
        if (element.hasAttribute(attribute)) {
          const original = element.getAttribute(attribute);
          const translated = translateValue(original);
          if (translated !== original) element.setAttribute(attribute, translated);
        }
      });
    });
  }

  function setLanguage(language) {
    if (!['en', 'sw'].includes(language)) return;
    currentLanguage = language;
    localStorage.setItem('rucu-language', language);
    document.documentElement.lang = language === 'en' ? 'en' : 'sw';
    document.title = language === 'en' ? 'RUCU Lost & Found' : 'RUCU Lost & Found';
    document.querySelectorAll('[data-language-choice]').forEach((button) => {
      button.setAttribute('aria-pressed', String(button.dataset.languageChoice === language));
    });
    translateInterface(app);
    translateInterface(toastRegion);
  }

  function languageControl() {
    return '<div class="language-control" role="group" aria-label="Language / Lugha" title="Choose interface language">' +
      '<span class="language-mark" aria-hidden="true">Aa</span>' +
      [['en','EN'],['sw','KISW']].map(([value, label]) =>
        '<button type="button" data-action="set-language" data-language-choice="' + value +
        '" aria-label="' + (value === 'en' ? 'English' : 'Kiswahili') + '" aria-pressed="' + (currentLanguage === value) + '">' + label + '</button>').join('') +
      '</div>';
  }


  function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (char) => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    })[char]);
  }

  // Preserve user-supplied names and descriptions when the interface language changes.
  function userText(value) {
    return '<span data-no-translate>' + escapeHtml(value) + '</span>';
  }

  function showWhatsAppShare(url) {
    if (!url || !url.startsWith('https://wa.me/?text=')) return;
    const node = document.createElement('div');
    node.className = 'app-toast';
    const label = document.createElement('span');
    label.textContent = 'Ujumbe wa ripoti uko tayari. ';
    const link = document.createElement('a');
    link.href = url;
    link.target = '_blank';
    link.rel = 'noopener noreferrer';
    link.textContent = 'Shiriki WhatsApp';
    link.className = 'text-white fw-bold';
    node.append(label, link);
    toastRegion.appendChild(node);
    window.setTimeout(() => node.remove(), 10000);
  }

  function toast(message, type = 'success') {
    const node = document.createElement('div');
    node.className = 'app-toast' + (type === 'error' ? ' error' : '');
    node.textContent = message;
    toastRegion.appendChild(node);
    window.setTimeout(() => node.remove(), 4200);
  }

  async function ensureCsrf() {
    if (state.csrf) return state.csrf;
    const response = await fetch('/api/auth/csrf', { credentials: 'same-origin' });
    const payload = await response.json();
    if (!response.ok || !payload.success) throw new Error(payload.message || 'Imeshindikana kupata CSRF token.');
    state.csrf = payload.data.csrf_token;
    return state.csrf;
  }

  async function api(path, options = {}) {
    const method = (options.method || 'GET').toUpperCase();
    const headers = { Accept: 'application/json', ...(options.headers || {}) };
    if (options.body !== undefined) headers['Content-Type'] = 'application/json';
    if (method !== 'GET' && method !== 'HEAD') headers['X-CSRF-Token'] = await ensureCsrf();

    let response;
    try {
      response = await fetch(path, {
        method,
        headers,
        credentials: 'same-origin',
        body: options.body === undefined ? undefined : JSON.stringify(options.body)
      });
    } catch (error) {
      throw new Error('Imeshindikana kuwasiliana na server. Hakikisha API imewashwa.');
    }

    let payload;
    try { payload = await response.json(); }
    catch (error) { throw new Error('Server imerudisha majibu yasiyo sahihi.'); }

    if (!response.ok || payload.success === false) {
      if (response.status === 419) state.csrf = null;
      throw new Error(payload.message || 'Ombi halikukamilika.');
    }
    if (payload.data && payload.data.csrf_token) state.csrf = payload.data.csrf_token;
    return payload.data || {};
  }


  async function uploadReportImage(reportId, file) {
    const headers = { Accept: 'application/json', 'X-CSRF-Token': await ensureCsrf() };
    const formData = new FormData();
    formData.append('image', file);
    const response = await fetch('/api/reports/' + encodeURIComponent(reportId) + '/attachments', {
      method: 'POST', headers, credentials: 'same-origin', body: formData
    });
    let payload;
    try { payload = await response.json(); }
    catch (error) { throw new Error('Server imerudisha majibu yasiyo sahihi wakati wa kupakia picha.'); }
    if (!response.ok || payload.success === false) throw new Error(payload.message || 'Picha haikupakiwa.');
    return payload.data || {};
  }

  function filterableCards(items, renderer, key) {
    const statuses = [...new Set(items.map((item) => item.status).filter(Boolean))];
    const types = [...new Set(items.map((item) => item.report_type).filter(Boolean))];
    return '<div class="filter-toolbar panel mb-3">' +
      '<input class="form-control" type="search" data-filter-search="' + key + '" placeholder="Tafuta kwa jina, reference, maelezo au eneo..." aria-label="Tafuta taarifa">' +
      '<select class="form-select" data-filter-status="' + key + '" aria-label="Chuja kwa hali"><option value="">Hali zote</option>' +
      statuses.map((status) => '<option value="' + escapeHtml(status) + '">' + escapeHtml(statusNames[status] || status) + '</option>').join('') + '</select>' +
      (types.length ? '<select class="form-select" data-filter-type="' + key + '" aria-label="Chuja aina ya ripoti"><option value="">Aina zote</option>' +
        types.map((type) => '<option value="' + escapeHtml(type) + '">' + (type === 'lost' ? 'Vilivyopotea' : 'Vilivyopatikana') + '</option>').join('') + '</select>' : '') +
      '</div><div id="' + key + '-results">' + items.map((item) =>
        '<div class="filter-item" data-search="' + escapeHtml([item.item_name, item.reference_code, item.description, item.location, item.reporter_name].filter(Boolean).join(' ').toLowerCase()) +
        '" data-status="' + escapeHtml(item.status || '') + '" data-type="' + escapeHtml(item.report_type || '') + '">' + renderer(item) + '</div>').join('') + '</div>';
  }

  function applyListFilters(key) {
    const search = document.querySelector('[data-filter-search="' + key + '"]')?.value.trim().toLowerCase() || '';
    const status = document.querySelector('[data-filter-status="' + key + '"]')?.value || '';
    const type = document.querySelector('[data-filter-type="' + key + '"]')?.value || '';
    const container = document.getElementById(key + '-results');
    if (!container) return;
    let visible = 0;
    container.querySelectorAll('.filter-item').forEach((item) => {
      const show = item.dataset.search.includes(search) && (!status || item.dataset.status === status) && (!type || item.dataset.type === type);
      item.hidden = !show;
      if (show) visible++;
    });
    let empty = container.querySelector('.filter-no-results');
    if (!visible && !empty) {
      empty = document.createElement('div'); empty.className = 'filter-no-results panel empty-state';
      empty.textContent = 'Hakuna taarifa inayolingana na utafutaji wako.'; container.appendChild(empty);
    } else if (visible && empty) empty.remove();
  }

  function showLoading(message = 'Inapakia taarifa...') {
    document.getElementById('main-content').innerHTML =
      '<div class="panel empty-state"><span class="spinner-border spinner-border-sm text-success me-2"></span>' +
      escapeHtml(message) + '</div>';
  }

  function dateLabel(value) {
    if (!value) return '—';
    const date = new Date(String(value).replace(' ', 'T'));
    return Number.isNaN(date.getTime()) ? escapeHtml(value) :
      date.toLocaleString('sw-TZ', { dateStyle: 'medium', timeStyle: 'short' });
  }

  function pill(status) {
    return '<span class="status-pill ' + statusClass(status) + '">' +
      escapeHtml(statusNames[status] || status || 'Haijulikani') + '</span>';
  }

  function emptyState(icon, title, description, action = '') {
    return '<div class="panel empty-state"><div class="empty-icon">' + icon + '</div><h3>' +
      escapeHtml(title) + '</h3><p class="mb-0">' + escapeHtml(description) + '</p>' + action + '</div>';
  }

  function heading(title, description, action = '', preserveTitle = false, preserveDescription = false) {
    return '<div class="page-heading"><div><h1' + (preserveTitle ? ' data-no-translate' : '') + '>' + escapeHtml(title) +
      '</h1><p' + (preserveDescription ? ' data-no-translate' : '') + '>' + escapeHtml(description) + '</p></div>' + action + '</div>';
  }


  function setTheme(theme) {
    if (!['light', 'dark', 'campus'].includes(theme)) return;
    document.body.dataset.theme = theme;
    document.querySelector('meta[name="theme-color"]')?.setAttribute('content', theme === 'dark' ? '#17131b' : theme === 'campus' ? '#edf4f1' : '#f6f3f8');
    localStorage.setItem('rucu-theme', theme);
    document.querySelectorAll('[data-theme-choice]').forEach((button) => {
      button.setAttribute('aria-pressed', String(button.dataset.themeChoice === theme));
    });
  }

  function themeControl() {
    const current = document.body.dataset.theme || 'light';
    return '<div class="theme-control" aria-label="Badili theme">' +
      [['light','Mwangaza'],['dark','Usiku'],['campus','Aurora']].map(([value,label]) =>
        '<button type="button" data-action="set-theme" data-theme-choice="' + value +
        '" aria-pressed="' + (current === value) + '">' + label + '</button>').join('') + '</div>';
  }

  function renderLanding() {
    state.user = null;
    app.innerHTML = `
      <div class="landing-page">
        <header class="landing-nav">
          <div class="landing-brand"><span class="landing-brand-mark">LF</span><span>RUCU <span class="text-secondary">Lost & Found</span></span></div>
          <div class="landing-nav-actions">${languageControl()}${themeControl()}
            <button class="btn btn-outline-success btn-sm px-3" data-action="landing-auth" data-mode="login">Ingia</button>
            <button class="btn btn-success btn-sm px-3" data-action="landing-auth" data-mode="register">Fungua akaunti</button>
          </div>
        </header>
        <main>
          <section class="landing-hero">
            <div>
              <div class="landing-eyebrow">Huduma rasmi ya RUCU</div>
              <h1>Kitu kimepotea? <span>Tukitafute pamoja.</span></h1>
              <p class="landing-lead">Sehemu moja ya kuripoti vitu vilivyopotea au kupatikana chuoni, kufuatilia taarifa na kurejesha mali kwa njia salama na yenye uwazi.</p>
              <div class="landing-hero-actions">
                <button class="btn btn-success btn-lg px-4" data-action="landing-auth" data-mode="register">Anza kutumia mfumo <span aria-hidden="true">→</span></button>
                <button class="btn btn-outline-success btn-lg px-4" data-action="landing-auth" data-mode="login">Ingia kwenye akaunti</button>
              </div>
              <p class="small text-secondary mt-3 mb-0">Kwa wanachuo na watumishi wa RUCU.</p>
            </div>
            <div class="landing-visual">
              <img class="landing-photo" src="https://images.unsplash.com/photo-1562774053-701939374585?auto=format&fit=crop&w=1200&q=85" alt="Picha ya mfano wa mazingira ya chuo kikuu" loading="eager">
              <div class="landing-photo-frame"></div>
              <div class="landing-photo-tag">Poteza. Ripoti. Linganisha. Rejesha.</div>
            </div>
          </section>
          <section class="landing-section">
            <div class="landing-section-head"><div class="landing-eyebrow">Jinsi inavyofanya kazi</div><h2>Kurudisha kilichopotea, hatua kwa hatua.</h2><p class="text-secondary">Mfumo unaunganisha ripoti, mapendekezo ya vitu vinavyofanana na uhakiki wa Msimamizi katika sehemu moja.</p></div>
            <div class="row g-3">
              <div class="col-md-4"><article class="landing-feature"><div class="landing-feature-icon">＋</div><h3>1. Toa taarifa</h3><p>Ripoti kitu ulichopoteza au ulichokipata kwa maelezo yanayosaidia kukitambua.</p></article></div>
              <div class="col-md-4"><article class="landing-feature"><div class="landing-feature-icon">⌕</div><h3>2. Pata ulinganifu</h3><p>Angalia mapendekezo ya vitu vinavyoweza kufanana na taarifa yako.</p></article></div>
              <div class="col-md-4"><article class="landing-feature"><div class="landing-feature-icon">✓</div><h3>3. Hakiki na rejesha</h3><p>Msimamizi huthibitisha umiliki kabla ya kitu kukabidhiwa kwa mhusika.</p></article></div>
            </div>
          </section>
        </main>
        <footer class="landing-footer"><span>RUCU Lost & Found · Mfumo wa vitu vilivyopotea na kupatikana</span><span>Developed by Dream in Binary</span></footer>
      </div>`;
  }

  function renderAuth(mode = 'login') {
    state.user = null;
    const registerFields = mode === 'register'
      ? '<div class="mb-3"><label class="form-label" for="full-name">Jina kamili</label><input class="form-control" id="full-name" name="full_name" autocomplete="name" required minlength="2" maxlength="150"></div>' +
        '<div class="mb-3"><label class="form-label" for="phone">Namba ya simu (hiari)</label><input class="form-control" id="phone" name="phone" autocomplete="tel" maxlength="30"></div>' +
        '<div class="mb-3"><label class="form-label" for="course-id">Course / Programme</label><select class="form-select" id="course-id" name="course_id"><option value="">Chagua course (hiari kwa sasa)</option></select><div class="form-text">Matangazo ya course yako yataonekana hapa baada ya kuchagua course.</div></div>'
      : '';
    app.innerHTML = `
      <div class="auth-layout">
        <aside class="auth-aside">
          <div>
            <div class="brand-mark">LF</div>
            <h1>Kitu kimepotea? Tusaidie kukipata.</h1>
            <p>Mfumo mmoja wa RUCU wa kuripoti vitu vilivyopotea au kupatikana, kufuatilia taarifa na kuthibitisha umiliki kwa usalama.</p>
            <div class="auth-points">
              <div class="auth-point"><span>✓</span><span>Ripoti na fuatilia kwa reference number.</span></div>
              <div class="auth-point"><span>✓</span><span>Pata taarifa za vitu vinavyoweza kufanana.</span></div>
              <div class="auth-point"><span>✓</span><span>Uhakiki wa umiliki unasimamiwa na msimamizi.</span></div>
            </div>
          </div>
          <footer class="small text-white-50">RUCU University · Lost & Found</footer>
        </aside>
        <main class="auth-main">
          <div class="auth-theme">${languageControl()}${themeControl()}</div>
          <div class="auth-card">
            <div class="mb-4"><div class="text-success fw-bold small mb-2">RUCU LOST & FOUND</div>
              <h2>Karibu kwenye mfumo</h2><p class="text-secondary mb-0">Ingia au fungua akaunti ya mwanachuo.</p>
            </div>
            <div class="auth-switch" role="tablist">
              <button type="button" data-action="auth-mode" data-mode="login" class="${mode === 'login' ? 'active' : ''}">Ingia</button>
              <button type="button" data-action="auth-mode" data-mode="register" class="${mode === 'register' ? 'active' : ''}">Jisajili</button>
            </div>
            <form id="auth-form" novalidate>
              ${registerFields}
              <div class="mb-3"><label class="form-label" for="email">Barua pepe</label><input class="form-control" id="email" name="email" type="email" autocomplete="email" required maxlength="190"></div>
              <div class="mb-3"><label class="form-label" for="password">Nenosiri</label><input class="form-control" id="password" name="password" type="password" autocomplete="${mode === 'login' ? 'current-password' : 'new-password'}" required minlength="8" maxlength="72"></div>
              <button class="btn btn-success w-100 py-2 mt-2" type="submit">${mode === 'login' ? 'Ingia kwenye akaunti' : 'Tuma usajili'}</button>
              <div id="auth-feedback" class="small text-danger mt-3" role="alert"></div>
            </form>
            <p class="small text-secondary mt-4 mb-0">${mode === 'register' ? 'Akaunti mpya itasubiri kuidhinishwa na msimamizi.' : 'Akaunti zilizosajiliwa zinahitaji kuidhinishwa kabla ya kuingia.'}</p>
          </div>
        </main>
      </div>`;
    if (mode === 'register') {
      api('/api/courses').then((data) => {
        const select = document.getElementById('course-id');
        if (!select) return;
        select.innerHTML = '<option value="">Chagua course (hiari)</option>' + (data.courses || []).map((course) =>
          '<option value="' + escapeHtml(course.id) + '">' + escapeHtml(course.code + ' — ' + course.name) + '</option>'
        ).join('');
        if (!data.courses.length) select.disabled = true;
      }).catch(() => {
        const select = document.getElementById('course-id');
        if (select) select.innerHTML = '<option value="">Course hazipatikani kwa sasa</option>';
      });
    }
  }

  function navItems() {
    if (state.user.role === 'admin') return [
      ['overview', '⌂', 'Muhtasari'], ['reports', '▤', 'Ripoti zote'], ['matches', '◎', 'Ulinganishaji'],
      ['claims', '✓', 'Uhakiki wa madai'], ['pending', '♙', 'Akaunti zinazosubiri'],
      ['groups', '▦', 'Groups za mfumo'], ['matching-settings', '⚙', 'Mipangilio ya matching'], ['whatsapp', '◉', 'Usambazaji WhatsApp'], ['announcements', '▣', 'Matangazo'], ['activity', '▤', 'Historia ya usimamizi'], ['notifications', '♧', 'Taarifa']
    ];
    return [
      ['overview', '⌂', 'Muhtasari'], ['reports', '▤', 'Ripoti zangu'], ['create', '+', 'Ripoti kitu'],
      ['matches', '◎', 'Possible matches'], ['groups', '▦', 'Groups za chuo'], ['claims', '✓', 'Claims zangu'], ['announcements', '▣', 'Matangazo'], ['notifications', '♧', 'Taarifa']
    ];
  }

  function renderShell() {
    const initials = (state.user.full_name || 'U').trim().split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase();
    app.innerHTML = `
      <header class="app-topbar"><div class="topbar-inner">
        <div class="brand-lockup"><div class="brand-symbol">LF</div><div><div class="brand-name">RUCU Lost & Found</div><div class="brand-subtitle">Mfumo wa vitu vilivyopotea na kupatikana</div></div></div>
        <div class="topbar-actions">${languageControl()}${themeControl()}<div class="user-chip"><div class="user-avatar">${escapeHtml(initials)}</div><div class="small"><div class="user-name fw-semibold" data-no-translate>${escapeHtml(state.user.full_name)}</div>${state.user.role !== 'student' ? '<div class="text-secondary" style="font-size:.7rem">' + escapeHtml(state.user.role === 'admin' ? 'Msimamizi' : (roleNames[state.user.role] || state.user.role)) + '</div>' : ''}</div></div><button class="btn btn-sm btn-outline-secondary" data-action="toggle-nav" aria-expanded="false" aria-controls="side-nav">Menyu</button><button class="btn btn-sm btn-outline-secondary" data-action="logout">Toka</button></div>
      </div></header>
      <div class="app-layout">
        <aside class="sidebar"><div class="sidebar-label">Menyu kuu</div><nav class="side-nav" id="side-nav"></nav>
          <div class="sidebar-note">Taarifa za siri za umiliki hazionekani kwa watumiaji wa kawaida. Msimamizi ndiye anayezihakiki.</div>
        </aside>
        <main class="main-content" id="main-content" tabindex="-1"></main>
      </div>
      <footer class="app-footer"><span>RUCU Lost & Found · Mfumo wa usimamizi wa vitu</span><span>Developed by Dream in Binary</span></footer>`;
    renderNav();
    loadTab('overview');
  }

  function renderNav() {
    const nav = document.getElementById('side-nav');
    if (!nav) return;
    nav.innerHTML = navItems().map(([key, icon, label]) =>
      '<button type="button" data-action="navigate" data-tab="' + key + '" class="' +
      (state.tab === key ? 'active' : '') + '"><span class="nav-icon">' + icon +
      '</span><span>' + label + '</span>' + (key === 'notifications' && state.cache.unread ?
        '<span class="nav-count">' + state.cache.unread + '</span>' : '') + '</button>'
    ).join('');
  }

  async function loadTab(tab) {
    state.tab = tab;
    renderNav();
    showLoading();
    try {
      if (state.user.role === 'student') await loadStudentTab(tab);
      else if (state.user.role === 'admin') await loadAdminTab(tab);
      else throw new Error('Aina ya akaunti haitambuliki.');
    } catch (error) {
      document.getElementById('main-content').innerHTML = emptyState('!', 'Imeshindikana kupakia', error.message,
        '<button class="btn btn-outline-success btn-sm mt-3" data-action="reload-tab">Jaribu tena</button>');
    }
  }

  async function loadStudentTab(tab) {
    const main = document.getElementById('main-content');
    if (tab === 'overview') {
      const [reports, matches, claims, notifications] = await Promise.all([
        api('/api/reports/mine'), api('/api/matches/mine'), api('/api/claims/mine'), api('/api/notifications')
      ]);
      state.cache.unread = notifications.unread_count || 0;
      renderNav();
      main.innerHTML = heading('Habari, ' + state.user.full_name.split(' ')[0], 'Huu ni muhtasari wa taarifa zako za Lost & Found.') +
        '<div class="row g-3 mb-4">' +
        stat('Ripoti zako', reports.reports.length, '▤') +
        stat('Possible matches', matches.matches.length, '◎') +
        stat('Claims zako', claims.claims.length, '✓') +
        stat('Hazijasomwa', notifications.unread_count || 0, '♧') + '</div>' +
        '<div class="panel"><div class="d-flex justify-content-between align-items-center mb-3"><div><h2 class="section-title">Ripoti za hivi karibuni</h2><div class="section-subtitle">Taarifa ulizowasilisha</div></div><button class="btn btn-sm btn-outline-success" data-action="navigate" data-tab="reports">Ona zote</button></div>' +
        (reports.reports.length ? reports.reports.slice(0, 4).map(reportCard).join('') :
          emptyState('▤', 'Bado huna ripoti', 'Ukiripoti kitu kilichopotea au kupatikana, kitaonekana hapa.')) + '</div>';
      return;
    }
    if (tab === 'reports') {
      const data = await api('/api/reports/mine');
      state.cache.reports = data.reports;
      main.innerHTML = heading('Ripoti zangu', 'Fuatilia na tafuta taarifa ulizowasilisha.', '<button class="btn btn-success" data-action="navigate" data-tab="create">+ Ripoti kitu</button>') +
        (data.reports.length ? filterableCards(data.reports, reportCard, 'student-reports') :
          emptyState('▤', 'Hakuna ripoti bado', 'Anza kwa kutuma taarifa ya kitu kilichopotea au kupatikana.', '<button class="btn btn-success mt-3" data-action="navigate" data-tab="create">Tengeneza ripoti</button>'));
      return;
    }
    if (tab === 'groups') { await renderStudentPlatformGroups(); return; }
    if (tab === 'create') { await renderReportForm(); return; }
    if (tab === 'matches') {
      const data = await api('/api/matches/mine');
      main.innerHTML = heading('Vitu vinavyoweza kufanana', 'Mapendekezo ya vitu vilivyopatikana yanayoweza kuhusiana na ripoti zako.') +
        '<div class="alert alert-info small">Alama ya kufanana ni pendekezo tu, si uthibitisho wa umiliki. Msimamizi atahakiki claim yako.</div>' +
        (data.matches.length ? data.matches.map(memberMatchCard).join('') :
          emptyState('◎', 'Hakuna match kwa sasa', 'Mfumo utakuonyesha mapendekezo pale taarifa zinazofanana zitakapopatikana.'));
      return;
    }
    if (tab === 'claims') {
      const data = await api('/api/claims/mine');
      main.innerHTML = heading('Claims zangu', 'Fuatilia maombi yako ya kuthibitisha umiliki.') +
        (data.claims.length ? data.claims.map(claimCard).join('') :
          emptyState('✓', 'Bado huna claim', 'Ukiwa na possible match, unaweza kuwasilisha claim kwa msimamizi.'));
      return;
    }
    if (tab === 'announcements') { await renderAnnouncements(); return; }
    if (tab === 'notifications') { await renderNotifications(); return; }
  }

  function stat(label, value, icon) {
    return '<div class="col-6 col-xl-3"><div class="stat-card"><div class="d-flex justify-content-between"><div class="stat-label">' +
      escapeHtml(label) + '</div><div class="stat-icon">' + icon + '</div></div><div class="stat-value">' +
      escapeHtml(value) + '</div></div></div>';
  }

  function reportAttachmentMarkup(report) {
    let attachments = report.attachments || [];
    if (typeof attachments === 'string') {
      try { attachments = JSON.parse(attachments); } catch (error) { attachments = []; }
    }
    if (!Array.isArray(attachments) || attachments.length === 0) return '';
    return '<div class="report-attachments">' + attachments.map((attachment) =>
      '<img class="report-thumbnail" loading="lazy" alt="Picha ya kitu kilichoripotiwa" src="/api/reports/' +
      encodeURIComponent(report.id) + '/attachments/' + encodeURIComponent(attachment.id) + '">'
    ).join('') + '</div>';
  }

  function reportCard(report) {
    return '<article class="data-card"><div class="data-card-head"><div><h3>' + userText(report.item_name) +
      '</h3><div class="data-meta">' + userText(report.reference_code) + ' · ' + userText(report.category || '') +
      ' · ' + (report.report_type === 'lost' ? 'Kilichopotea' : 'Kilichopatikana') + '</div></div>' +
      pill(report.status) + '</div><div class="data-description">' + userText(report.description) +
      '</div>' + reportAttachmentMarkup(report) + '<div class="data-meta">Mahali: ' + userText(report.location) + ' · Tarehe: ' +
      userText(report.incident_date) + '</div>' +
      (state.user?.role === 'student' && ['submitted','under_review','possible_match'].includes(report.status)
        ? '<div class="d-flex justify-content-end mt-2"><button class="btn btn-sm btn-outline-success" data-action="edit-report" data-report="' + escapeHtml(report.id) + '">Hariri ripoti</button></div>' : '') + '</article>';
  }

  function matchConfidenceLabel(score) {
    const value = Number(score) || 0;
    if (value >= 80) return 'Ulinganifu mkubwa';
    if (value >= 60) return 'Ulinganifu wa wastani';
    return 'Ulinganifu wa chini';
  }

  function memberMatchCard(match) {
    const reasons = Array.isArray(match.reasons) ? match.reasons : [];
    return '<article class="data-card"><div class="data-card-head"><div><div class="data-meta mb-1">' +
      userText(match.category) + ' · Ref: ' + userText(match.found_reference_code) + '</div><h3>' +
      userText(match.found_item_name) + '</h3><div class="data-meta">' + matchConfidenceLabel(match.score) + '</div></div><div class="score-ring">' +
      escapeHtml(Math.round(Number(match.score))) + '%</div></div><div class="data-description">' +
      userText(match.found_description) + '</div>' + reportAttachmentMarkup({ id: match.found_report_id, attachments: match.found_attachments }) + '<div class="data-meta">Rangi: ' +
      userText(match.found_colour || 'Haijatajwa') + ' · Mahali: ' + userText(match.found_location) +
      '</div><div class="reason-list">' + reasons.map((reason) => '<span class="reason-chip" data-no-translate>' +
        escapeHtml(typeof reason === 'string' ? reason : (reason.label || reason.reason || 'Kigezo kinafanana')) +
        '</span>').join('') + '</div>' +
      (match.review_status === 'confirmed'
        ? '<div class="alert alert-success small mt-3 mb-0">Msimamizi amethibitisha ulinganifu wa awali. Unaweza kuwasilisha claim ili umiliki wako uhakikiwe.</div><div class="d-flex justify-content-end mt-3"><button class="btn btn-sm btn-success" data-action="open-claim" data-match="' + escapeHtml(match.id) + '">Wasilisha claim</button></div>'
        : '<div class="alert alert-light small mt-3 mb-0">Huu ni ulinganifu wa awali. Subiri ukaguzi na uthibitisho wa Msimamizi kabla ya kuwasilisha claim.</div>') +
      '</article>';
  }

  function claimCard(claim) {
    return '<article class="data-card"><div class="data-card-head"><div><h3>' +
      userText(claim.lost_item_name || 'Claim') + ' ↔ ' + userText(claim.found_item_name || '') +
      '</h3><div class="data-meta">Claim #' + escapeHtml(claim.id) + ' · Match score ' +
      escapeHtml(claim.match_score) + '%</div></div>' + pill(claim.status) + '</div>' +
      (claim.decision_reason ? '<div class="data-description">' + userText(claim.decision_reason) + '</div>' : '') +
      (claim.status === 'more_information_required' ? '<div class="mt-3"><label class="form-label" for="claim-response-' +
        escapeHtml(claim.id) + '">Jibu ombi la Msimamizi</label><textarea class="form-control mb-2" id="claim-response-' +
        escapeHtml(claim.id) + '" rows="2" maxlength="2000" placeholder="Andika taarifa za ziada..."></textarea><button class="btn btn-sm btn-success" data-action="claim-response" data-claim="' +
        escapeHtml(claim.id) + '">Tuma jibu</button></div>' : '') + '</article>';
  }

  async function renderReportForm(reportToEdit = null) {
    const main = document.getElementById('main-content');
    const data = await api('/api/reports/categories');
    main.innerHTML = heading('Ripoti kitu', 'Jaza taarifa sahihi kadri unavyoweza. Taarifa za siri za umiliki zitaonekana kwa Msimamizi pekee.') +
      '<form id="report-form" class="panel" enctype="multipart/form-data"><input type="hidden" name="report_id" value="' + escapeHtml(reportToEdit?.id || '') + '"><div class="row g-3">' +
      '<div class="col-md-6"><label class="form-label" for="report-type">Aina ya ripoti</label><select class="form-select" id="report-type" name="report_type"><option value="lost">Nimepoteza kitu</option><option value="found">Nimepata kitu</option></select></div>' +
      '<div class="col-md-6"><label class="form-label" for="category-id">Aina ya kitu</label><select class="form-select" id="category-id" name="category_id" required><option value="">Chagua aina</option>' +
      data.categories.map((category) => '<option value="' + escapeHtml(category.id) + '">' + escapeHtml(category.name) + '</option>').join('') +
      '</select></div><div class="col-md-6"><label class="form-label" for="item-name">Jina la kitu</label><input class="form-control" id="item-name" name="item_name" maxlength="120" required></div>' +
      '<div class="col-md-6"><label class="form-label" for="incident-date">Tarehe ya tukio</label><input class="form-control" type="date" id="incident-date" name="incident_date" required></div>' +
      '<div class="col-12"><label class="form-label" for="description">Maelezo ya kitu</label><textarea class="form-control" id="description" name="description" rows="3" minlength="5" maxlength="5000" required></textarea></div>' +
      '<div class="col-md-6"><label class="form-label" for="colour">Rangi (hiari)</label><input class="form-control" id="colour" name="colour" maxlength="60"></div>' +
      '<div class="col-md-6"><label class="form-label" for="brand-model">Brand / Model (hiari)</label><input class="form-control" id="brand-model" name="brand_model" maxlength="120"></div>' +
      '<div class="col-md-6"><label class="form-label" for="location">Mahali kilipopotea/kupatikana</label><input class="form-control" id="location" name="location" maxlength="180" required></div>' +
      '<div class="col-md-6"><label class="form-label" for="approx-time">Muda (hiari)</label><input class="form-control" type="time" id="approx-time" name="approximate_time"></div>' +
      '<div class="col-12"><label class="form-label" for="distinctive">Alama za kipekee (hiari)</label><textarea class="form-control" id="distinctive" name="distinctive_features" rows="2" maxlength="2000"></textarea></div>' +
      '<div class="col-12"><label class="form-label" for="report-image">Picha za kitu (hiari)</label><input class="form-control" type="file" id="report-image" name="image" accept="image/jpeg,image/png,image/webp" multiple><div class="form-text">Unaweza kuchagua picha hadi 3. JPG, PNG au WEBP; kila picha isizidi MB 5. Epuka kuweka siri ya umiliki kwenye picha inayoonekana kwa wengine.</div><div id="report-image-feedback" class="form-text" aria-live="polite"></div></div>' +
      '<div class="col-12" id="ownership-field"><div class="secret-panel"><label class="form-label" for="ownership-clue">Siri ya kuthibitisha umiliki</label><textarea class="form-control" id="ownership-clue" name="ownership_clue" rows="2" maxlength="2000" placeholder="Mfano: alama ya ndani, sticker iliyofichika au kitu kilichomo ndani."></textarea><div class="small mt-2">Hii haitatangazwa kwenye ripoti. Msimamizi pekee ndiye atakayeiona wakati wa uhakiki.</div></div></div>' +
      '<div class="col-12 d-none" id="custody-field"><label class="form-label" for="custody-location">Kitu kimehifadhiwa wapi?</label><input class="form-control" id="custody-location" name="custody_location" maxlength="180" placeholder="Mfano: Ofisi ya Lost & Found"></div>' +
      '<div class="col-12 d-flex justify-content-end gap-2"><button type="button" class="btn btn-outline-secondary" data-action="navigate" data-tab="reports">Ghairi</button><button type="submit" class="btn btn-success">' + (reportToEdit ? 'Hifadhi mabadiliko' : 'Tuma ripoti') + '</button></div></div></form>';
    const now = new Date();
    const localDate = new Date(now.getTime() - now.getTimezoneOffset() * 60000);
    document.getElementById('incident-date').value = localDate.toISOString().slice(0, 10);
    updateReportTypeFields();
    if (reportToEdit) {
      const form = document.getElementById('report-form');
      ['category_id','item_name','incident_date','description','colour','brand_model','location','approximate_time','distinctive_features','custody_location'].forEach((name) => {
        if (form.elements[name]) form.elements[name].value = reportToEdit[name] ?? '';
      });
      form.elements.report_type.value = reportToEdit.report_type;
      form.elements.report_type.disabled = true;
      form.querySelector('#ownership-clue').required = false;
      form.querySelector('#ownership-clue').placeholder = 'Acha wazi ili kuhifadhi siri iliyopo, au weka siri mpya.';
    }
  }

  function updateReportTypeFields() {
    const type = document.getElementById('report-type')?.value || 'lost';
    const lost = type === 'lost';
    document.getElementById('ownership-field')?.classList.toggle('d-none', !lost);
    document.getElementById('custody-field')?.classList.toggle('d-none', lost);
    const clue = document.getElementById('ownership-clue');
    const custody = document.getElementById('custody-location');
    if (clue) clue.required = lost;
    if (custody) custody.required = !lost;
  }

  async function loadOfficerTab(tab) {
    const main = document.getElementById('main-content');
    if (tab === 'overview') {
      const [reports, matches, claims, notifications] = await Promise.all([
        api('/api/officer/reports'), api('/api/officer/matches'), api('/api/officer/claims?status=pending'), api('/api/notifications')
      ]);
      state.cache.unread = notifications.unread_count || 0;
      renderNav();
      main.innerHTML = heading('Muhtasari wa usimamizi', 'Kagua ripoti, possible matches na madai ya umiliki.') +
        '<div class="row g-3 mb-4">' + stat('Ripoti zote', reports.reports.length, '▤') +
        stat('Possible matches', matches.matches.length, '◎') + stat('Claims mpya', claims.claims.length, '✓') +
        stat('Hazijasomwa', notifications.unread_count || 0, '♧') + '</div>' +
        '<div class="panel"><h2 class="section-title mb-3">Claims zinazohitaji hatua</h2>' +
        (claims.claims.length ? claims.claims.slice(0, 4).map(officerClaimCard).join('') :
          emptyState('✓', 'Hakuna claim inayosubiri', 'Claims mpya zitaonekana hapa.')) + '</div>';
      return;
    }
    if (tab === 'reports') {
      const data = await api('/api/officer/reports');
      main.innerHTML = heading('Ripoti zote', 'Tafuta na chuja taarifa za vitu vilivyoripotiwa na wanachuo.') +
        (data.reports.length ? filterableCards(data.reports, officerReportCard, 'officer-reports') :
          emptyState('▤', 'Hakuna ripoti', 'Ripoti mpya zitaonekana hapa.'));
      return;
    }
    if (tab === 'matches') {
      const data = await api('/api/officer/matches');
      main.innerHTML = heading('Ulinganifu wa taarifa', 'Mapendekezo yaliyopangwa kwa alama ya ulinganifu; kagua kila taarifa kabla ya kutoa uamuzi.') +
        (data.matches.length ? data.matches.map(officerMatchCard).join('') :
          emptyState('◎', 'Hakuna possible match', 'Mapendekezo mapya yataonekana hapa.'));
      return;
    }
    if (tab === 'claims') {
      const data = await api('/api/officer/claims');
      main.innerHTML = heading('Usimamizi wa claims', 'Kagua madai na thibitisha umiliki kabla ya makabidhiano.') +
        (data.claims.length ? data.claims.map(officerClaimCard).join('') :
          emptyState('✓', 'Hakuna claim', 'Claims za wanachuo zitaonekana hapa.'));
      return;
    }
    if (tab === 'announcements') { await renderAnnouncements(); return; }
    if (tab === 'notifications') { await renderNotifications(); return; }
  }

  function officerReportCard(report) {
    return '<article class="data-card"><div class="data-card-head"><div><h3>' +
      userText(report.item_name) + '</h3><div class="data-meta">' + userText(report.reference_code) +
      ' · ' + userText(report.reporter_name || '') + ' · ' + userText(report.report_type) +
      '</div></div>' + pill(report.status) + '</div><div class="data-description">' +
      userText(report.description) + '</div>' + reportAttachmentMarkup(report) + '<div class="d-flex justify-content-between align-items-center gap-2"><span class="data-meta">' +
      userText(report.location) + ' · ' + userText(report.incident_date) + '</span><button class="btn btn-sm btn-outline-success" data-action="report-detail" data-report="' +
      escapeHtml(report.id) + '">Fungua</button></div></article>';
  }

  function officerMatchCard(match) {
    const reasons = Array.isArray(match.reasons) ? match.reasons : [];
    return '<article class="data-card"><div class="data-card-head"><div><div class="data-meta">' +
      escapeHtml(match.category) + ' · ' + escapeHtml(match.lost_reference_code) + ' ↔ ' +
      escapeHtml(match.found_reference_code) + '</div><h3 class="mt-1">' +
      escapeHtml(match.lost_item_name) + ' ↔ ' + escapeHtml(match.found_item_name) +
      '</h3></div><div class="score-ring">' + escapeHtml(Math.round(Number(match.score))) + '%</div></div>' +
      '<div class="data-meta mt-2">Lost: ' + escapeHtml(match.lost_location) + ' · Found: ' +
      escapeHtml(match.found_location) + '</div><div class="reason-list">' +
      reasons.map((reason) => '<span class="reason-chip">' + escapeHtml(typeof reason === 'string' ? reason : (reason.label || reason.reason || 'Kigezo kinafanana')) + '</span>').join('') +
      '</div><div class="data-meta mt-2">' + matchConfidenceLabel(match.score) + '</div>' +
      (match.review_status === 'suggested'
        ? '<div class="d-flex justify-content-end mt-3"><button class="btn btn-sm btn-success" data-action="review-match" data-match="' + escapeHtml(match.id) + '">Anza ukaguzi</button></div>'
        : '<div class="mt-3"><label class="form-label small" for="match-decision-reason-' + escapeHtml(match.id) + '">Sababu ya uamuzi (inahitajika ukikataa)</label><textarea class="form-control form-control-sm mb-2" id="match-decision-reason-' + escapeHtml(match.id) + '" rows="2" maxlength="2000" placeholder="Eleza sababu ikiwa taarifa hazifanani..."></textarea><div class="d-flex flex-wrap gap-2"><button class="btn btn-sm btn-success" data-action="decide-match" data-match="' + escapeHtml(match.id) + '" data-decision="confirmed">Thibitisha match</button><button class="btn btn-sm btn-outline-danger" data-action="decide-match" data-match="' + escapeHtml(match.id) + '" data-decision="dismissed">Kataa match</button></div></div>') +
      '</article>';
  }

  function officerClaimCard(claim) {
    return '<article class="data-card"><div class="data-card-head"><div><h3>' +
      escapeHtml(claim.lost_item_name || 'Claim') + ' ↔ ' + escapeHtml(claim.found_item_name || '') +
      '</h3><div class="data-meta">' + escapeHtml(claim.claimant_name || '') + ' · ' +
      escapeHtml(claim.claimant_email || '') + ' · Claim #' + escapeHtml(claim.id) + '</div></div>' +
      pill(claim.status) + '</div><div class="data-description">' +
      escapeHtml(claim.message || 'Hakuna ujumbe wa ziada.') + '</div><div class="d-flex justify-content-end"><button class="btn btn-sm btn-success" data-action="claim-detail" data-claim="' +
      escapeHtml(claim.id) + '">Kagua claim</button></div></article>';
  }

  async function showReportDetail(id) {
    const data = await api('/api/officer/reports/' + encodeURIComponent(id));
    const report = data.report;
    const transitions = {
      submitted: ['under_review', 'rejected'],
      under_review: ['possible_match', 'verification_required', 'rejected'],
      possible_match: ['under_review', 'verification_required', 'rejected'],
      verification_required: ['under_review', 'rejected'],
      rejected: ['under_review', 'archived']
    };
    const options = (transitions[report.status] || []).map((status) =>
      '<option value="' + status + '">' + escapeHtml(statusNames[status] || status) + '</option>').join('');
    document.getElementById('main-content').innerHTML = heading('Taarifa ya ripoti', report.reference_code,
      '<button class="btn btn-outline-secondary" data-action="navigate" data-tab="reports">Rudi kwenye ripoti</button>', false, true) +
      '<div class="panel"><div class="d-flex justify-content-between mb-3"><h2 class="section-title">' +
      userText(report.item_name) + '</h2>' + pill(report.status) + '</div><div class="detail-grid">' +
      detail('Aina', report.report_type) + detail('Mwanachuo', report.reporter_name) +
      detail('Barua pepe', report.reporter_email) + detail('Simu', report.reporter_phone) +
      detail('Rangi', report.colour) + detail('Brand / Model', report.brand_model) +
      detail('Tarehe', report.incident_date) + detail('Muda', report.approximate_time) +
      detail('Mahali', report.location) + detail('Mahali pa kuhifadhi', report.custody_location) +
      '</div><hr><div class="detail-field"><small>Maelezo</small><p>' + userText(report.description) + '</p></div>' + reportAttachmentMarkup(report) +
      '<div class="detail-field"><small>Alama za kipekee</small><p>' + userText(report.distinctive_features || '—') + '</p></div>' +
      (report.ownership_clue ? '<div class="secret-panel mt-3"><strong>🔒 Siri ya umiliki — Msimamizi pekee</strong><p class="mb-0 mt-2">' + userText(report.ownership_clue) + '</p></div>' : '') +
      (options ? '<form id="report-status-form" class="border-top mt-4 pt-3"><input type="hidden" name="report_id" value="' + escapeHtml(report.id) + '"><label class="form-label" for="next-status">Badilisha hatua ya ukaguzi</label><div class="row g-2"><div class="col-md-5"><select class="form-select" id="next-status" name="status" required>' + options + '</select></div><div class="col-md-5"><input class="form-control" name="note" maxlength="1000" placeholder="Maelezo (hiari)"></div><div class="col-md-2"><button class="btn btn-success w-100">Hifadhi</button></div></div></form>' : '') + '</div>';
  }

  function detail(label, value) {
    return '<div class="detail-field"><small>' + escapeHtml(label) + '</small><strong>' + userText(value || '—') + '</strong></div>';
  }

  async function showClaimDetail(id) {
    const data = await api('/api/officer/claims/' + encodeURIComponent(id));
    const claim = data.claim;
    const main = document.getElementById('main-content');
    main.innerHTML = heading('Uhakiki wa claim', 'Claim #' + claim.id + ' · ' + (claim.claimant_name || ''), '', false, true) +
      '<div class="panel"><div class="d-flex justify-content-between align-items-start mb-3"><div><h2 class="section-title">' +
      userText(claim.lost_item_name) + ' ↔ ' + userText(claim.found_item_name) + '</h2><div class="data-meta">Match score: ' +
      escapeHtml(claim.match_score) + '% · ' + userText(claim.claimant_email) + '</div></div>' + pill(claim.status) + '</div>' +
      '<div class="detail-grid">' + detail('Lost reference', claim.lost_reference_code) +
      detail('Found reference', claim.found_reference_code) + detail('Rangi ya lost', claim.lost_colour) +
      detail('Rangi ya found', claim.found_colour) + detail('Mahali lost', claim.lost_location) +
      detail('Mahali found', claim.found_location) + detail('Hifadhi ya kitu', claim.custody_location) +
      detail('Mawasiliano', claim.claimant_phone) + '</div><hr><div class="detail-field"><small>Ujumbe wa claim</small><p>' +
      userText(claim.message || 'Hakuna ujumbe.') + '</p></div>' +
      '<div class="secret-panel mt-3"><strong>🔒 Siri ya umiliki — taarifa ya siri</strong><p class="mb-0 mt-2">' +
      userText(claim.ownership_clue || 'Hakuna siri iliyohifadhiwa.') + '</p><small class="d-block mt-2">Tumia taarifa hii kwa uhakiki wa ana kwa ana; usiishiriki na mtu asiyehusika.</small></div>' +
      (claim.status === 'pending' || claim.status === 'more_information_required' ?
        '<div class="mt-4"><label class="form-label" for="decision-reason">Sababu / maelekezo kwa mwanachuo</label><textarea id="decision-reason" class="form-control" rows="2" maxlength="2000" placeholder="Andika sababu ya kukataa au taarifa unazohitaji..."></textarea><div class="d-flex flex-wrap gap-2 mt-3"><button class="btn btn-success" data-action="claim-decision" data-claim="' + escapeHtml(claim.id) + '" data-status="approved">Idhinisha claim</button><button class="btn btn-outline-warning" data-action="claim-decision" data-claim="' + escapeHtml(claim.id) + '" data-status="more_information_required">Omba taarifa zaidi</button><button class="btn btn-outline-danger" data-action="claim-decision" data-claim="' + escapeHtml(claim.id) + '" data-status="rejected">Kataa claim</button></div></div>' : '') +
      (claim.status === 'approved' ? '<div class="border-top mt-4 pt-3"><div class="alert alert-success small">Claim imeidhinishwa. Hakikisha kitu kimekabidhiwa kwa mhusika kabla ya kurekodi makabidhiano.</div><label class="form-label" for="handover-notes">Maelezo ya makabidhiano (hiari)</label><textarea id="handover-notes" class="form-control mb-3" rows="2" maxlength="2000"></textarea><button class="btn btn-success" data-action="handover" data-claim="' + escapeHtml(claim.id) + '">Thibitisha makabidhiano halisi</button></div>' : '') +
      '</div>';
  }

  async function loadAdminTab(tab) {
    const main = document.getElementById('main-content');
    if (['reports', 'matches', 'claims'].includes(tab)) {
      await loadOfficerTab(tab);
      return;
    }
    if (tab === 'overview') {
      await loadOfficerTab('overview');
      return;
    }
    if (tab === 'pending') {
      const data = await api('/api/admin/users/pending');
      main.innerHTML = heading('Usimamizi wa akaunti', 'Idhinisha akaunti mpya za wanafunzi.') +
        (data.users.length ? data.users.map((user) =>
          '<article class="data-card"><div class="data-card-head"><div><h3>' + escapeHtml(user.full_name) +
          '</h3><div class="data-meta">' + escapeHtml(user.email) + ' · ' + escapeHtml(user.created_at) +
          '</div></div>' + pill(user.account_status) + '</div><div class="d-flex flex-wrap gap-2 mt-3">' +
          '<button class="btn btn-sm btn-success" data-action="approve-user" data-role="student" data-user="' + escapeHtml(user.id) + '">Idhinisha akaunti</button></div></article>'
        ).join('') : emptyState('♙', 'Hakuna akaunti zinazosubiri', 'Usajili mpya utaonekana hapa.'));
      return;
    }
    if (tab === 'activity') {
      const data = await api('/api/admin/activity');
      const actionNames = {
        account_activated: 'Akaunti imeidhinishwa',
        account_suspended: 'Akaunti imesimamishwa',
        user_role_changed: 'Role imebadilishwa',
        matching_settings_updated: 'Mipangilio ya Matching Engine imebadilishwa'
      };
      main.innerHTML = heading('Historia ya usimamizi', 'Rekodi za maamuzi na mabadiliko yaliyofanywa na Admin.') +
        (data.activities.length ? data.activities.map((item) => {
          let details = {};
          try { details = item.details ? JSON.parse(item.details) : {}; } catch (_) {}
          const summary = [
            details.previous_status && details.new_status ? details.previous_status + ' → ' + details.new_status : '',
            details.previous_role && details.new_role ? details.previous_role + ' → ' + details.new_role : '',
            details.assigned_role ? 'Role iliyotolewa: ' + details.assigned_role : '',
            details.minimum_score !== undefined ? 'Alama ya chini: ' + details.minimum_score + '%' : '',
            details.candidate_window_days !== undefined ? 'Dirisha: siku ' + details.candidate_window_days : '',
            details.candidate_limit !== undefined ? 'Candidates: ' + details.candidate_limit : ''
          ].filter(Boolean).join(' · ');
          return '<article class="data-card"><div class="data-card-head"><div><h3>' +
            escapeHtml(actionNames[item.action] || item.action) + '</h3><div class="data-meta">' +
            'Admin: ' + escapeHtml(item.actor_name) + ' · Akaunti: ' + escapeHtml(item.target_name) +
            '</div></div><span class="data-meta">' + escapeHtml(dateLabel(item.created_at)) +
            '</span></div>' + (summary ? '<div class="data-description">' + escapeHtml(summary) + '</div>' : '') +
            '</article>';
        }).join('') : emptyState('▤', 'Hakuna historia bado', 'Mabadiliko ya akaunti yataonekana hapa.'));
      return;
    }
    if (tab === 'matching-settings') { await renderMatchingSettings(); return; }
    if (tab === 'groups') { await renderAdminPlatformGroups(); return; }
    if (tab === 'whatsapp') { await renderAdminWhatsAppReports(); return; }
    if (tab === 'announcements') { await renderAdminAnnouncements(); return; }
    if (tab === 'notifications') { await renderNotifications(); return; }
  }


  async function renderMatchingSettings() {
    const data = await api('/api/admin/settings/matching');
    if (state.tab !== 'matching-settings') return;
    const settings = data.settings;
    const weightLabels = {
      category_base: 'Aina ya kitu',
      item_name: 'Jina la kitu',
      brand_model: 'Brand / Model',
      colour: 'Rangi',
      distinctive_features: 'Sifa za kipekee',
      description: 'Maelezo',
      location: 'Eneo',
      incident_date: 'Tarehe ya tukio',
      approximate_time: 'Muda wa tukio'
    };
    const weightFields = Object.entries(weightLabels).map(([key, label]) =>
      '<div class="col-md-4"><label class="form-label" for="matching-weight-' + key + '">' +
      escapeHtml(label) + ' (%)</label><input class="form-control" type="number" min="0" max="100" step="0.5" required id="matching-weight-' +
      key + '" name="weight_' + key + '" value="' + escapeHtml(settings.weights[key]) + '"></div>'
    ).join('');

    document.getElementById('main-content').innerHTML =
      heading('Mipangilio ya Matching Engine', 'Simamia vigezo vinavyotumika kutafuta na kupima taarifa zinazoweza kufanana.') +
      '<div class="alert alert-info small">Mabadiliko haya yanaathiri mapendekezo mapya. Uamuzi wa mwisho kuhusu umiliki bado unafanywa na Admin. Siri za umiliki hazitumiki kwenye alama za ulinganifu.</div>' +
      '<form id="matching-settings-form" class="panel">' +
      '<h3 class="section-title">Mipaka ya utafutaji</h3><div class="row g-3 mb-4">' +
      '<div class="col-md-4"><label class="form-label" for="matching-minimum-score">Alama ya chini (%)</label><input class="form-control" id="matching-minimum-score" name="minimum_score" type="number" min="0" max="100" step="0.5" required value="' + escapeHtml(settings.minimum_score) + '"><div class="form-text">Match iliyo chini ya kiwango hiki haitapendekezwa.</div></div>' +
      '<div class="col-md-4"><label class="form-label" for="matching-window-days">Dirisha la siku</label><input class="form-control" id="matching-window-days" name="candidate_window_days" type="number" min="1" max="365" step="1" required value="' + escapeHtml(settings.candidate_window_days) + '"><div class="form-text">Siku za nyuma na mbele ya tarehe ya tukio.</div></div>' +
      '<div class="col-md-4"><label class="form-label" for="matching-candidate-limit">Idadi ya candidates</label><input class="form-control" id="matching-candidate-limit" name="candidate_limit" type="number" min="1" max="500" step="1" required value="' + escapeHtml(settings.candidate_limit) + '"><div class="form-text">Idadi ya ripoti zinazochunguzwa kwa kila ripoti mpya.</div></div>' +
      '</div><hr><h3 class="section-title">Uzito wa vigezo vya ulinganifu</h3><p class="small text-secondary">Jumla ya uzito wote lazima iwe 100% ili alama zibaki kwenye kiwango cha 0–100.</p>' +
      '<div class="row g-3">' + weightFields + '</div>' +
      '<div class="d-flex flex-wrap align-items-center gap-3 mt-4"><button class="btn btn-success" type="submit">Hifadhi mipangilio</button><span class="small text-secondary">Mipaka salama: siku 1–365, candidates 1–500, alama 0–100.</span></div></form>';
  }

  async function renderAdminPlatformGroups() {
    const [groupData, courseData] = await Promise.all([
      api('/api/admin/groups'),
      api('/api/courses')
    ]);
    const groups = groupData.groups || [];
    const courses = courseData.courses || [];
    const courseOptions = '<option value="">Groups zote za chuo</option>' + courses.map((course) =>
      '<option value="' + escapeHtml(course.id) + '">' +
      escapeHtml(course.code + ' — ' + course.name) + '</option>'
    ).join('');
    const cards = groups.map((group) =>
      '<article class="data-card d-flex flex-wrap justify-content-between align-items-center gap-2">' +
      '<div><h3 class="mb-1">' + userText(group.name) + '</h3>' +
      '<div class="data-meta">' + userText(group.course_code || 'Chuo kizima') +
      ' · ' + escapeHtml(group.member_count) + ' wanachama · ' +
      escapeHtml(group.report_count) + ' taarifa</div>' +
      (group.description ? '<p class="data-description mb-0">' + userText(group.description) + '</p>' : '') +
      '</div><div class="d-flex gap-2"><button type="button" class="btn btn-sm btn-outline-primary" data-action="manage-platform-group-members" data-group="' +
      escapeHtml(group.id) + '">Wanachama</button><button type="button" class="btn btn-sm btn-outline-danger" data-action="delete-platform-group" data-group="' +
      escapeHtml(group.id) + '" data-name="' + escapeHtml(group.name) + '">Futa group</button></div></article>'
    ).join('');

    document.getElementById('main-content').innerHTML =
      heading('Usimamizi wa Groups za Mfumo', 'Tengeneza na simamia communication groups za ndani ya RUCU Lost & Found.') +
      '<div class="alert alert-info small">Haya ni makundi ya ndani ya mfumo, si WhatsApp groups. Ripoti mpya huingia kwenye groups zote zinazotumika; Matching Intelligence Engine hulinganisha taarifa kutoka database nzima, hata zikitoka groups tofauti.</div>' +
      '<section class="panel mb-4"><h3 class="section-title">Tengeneza group jipya</h3>' +
      '<div class="row g-3"><div class="col-md-5"><label class="form-label" for="platform-group-name">Jina la group</label>' +
      '<input class="form-control" id="platform-group-name" maxlength="120" placeholder="Mfano: BCS" required></div>' +
      '<div class="col-md-4"><label class="form-label" for="platform-group-course">Walengwa</label>' +
      '<select class="form-select" id="platform-group-course">' + courseOptions + '</select></div>' +
      '<div class="col-md-3"><label class="form-label" for="platform-group-description">Maelezo (hiari)</label>' +
      '<input class="form-control" id="platform-group-description" maxlength="500" placeholder="Wanachuo wa BCS"></div></div>' +
      '<button type="button" class="btn btn-success mt-3" data-action="create-platform-group">Tengeneza group</button></section>' +
      '<section><div class="d-flex justify-content-between align-items-center mb-2"><h3 class="section-title">Groups zilizopo (' +
      groups.length + ')</h3><button class="btn btn-sm btn-outline-secondary" data-action="reload-tab">Onyesha upya</button></div>' +
      (cards || emptyState('▦', 'Hakuna group bado', 'Tengeneza group la kwanza kwa kutumia fomu hapo juu.')) + '</section>';
  }

  async function renderAdminPlatformGroupMembers(groupId) {
    const data = await api('/api/admin/groups/' + encodeURIComponent(groupId) + '/members');
    const group = data.group;
    const members = data.members || [];
    const available = data.available_students || [];
    const options = '<option value="">Chagua mwanafunzi</option>' + available.map((student) =>
      '<option value="' + escapeHtml(student.id) + '">' + escapeHtml(student.full_name) +
      ' · ' + escapeHtml(student.course_code || 'Bila course') + '</option>'
    ).join('');
    const memberCards = members.map((member) =>
      '<article class="data-card d-flex flex-wrap justify-content-between align-items-center gap-2">' +
      '<div><h3 class="mb-1">' + userText(member.full_name) + '</h3><div class="data-meta">' +
      userText(member.email) + ' · ' + userText(member.course_code || 'Bila course') + '</div></div>' +
      '<button type="button" class="btn btn-sm btn-outline-danger" data-action="remove-platform-group-member" data-group="' +
      escapeHtml(groupId) + '" data-user="' + escapeHtml(member.id) + '" data-name="' +
      escapeHtml(member.full_name) + '">Ondoa</button></article>'
    ).join('');

    document.getElementById('main-content').innerHTML =
      heading('Wanachama: ' + group.name, 'Simamia wanafunzi waliopo kwenye group hili.',
        '<button class="btn btn-sm btn-outline-secondary" data-action="navigate" data-tab="groups">Rudi kwenye groups</button>', true) +
      '<section class="panel mb-4"><h3 class="section-title">Ongeza mwanafunzi</h3>' +
      '<div class="row g-2 align-items-end"><div class="col-md-9"><label class="form-label" for="platform-group-add-student">Mwanafunzi</label>' +
      '<select class="form-select" id="platform-group-add-student">' + options + '</select></div>' +
      '<div class="col-md-3"><button type="button" class="btn btn-success w-100" data-action="add-platform-group-member" data-group="' +
      escapeHtml(groupId) + '"' + (available.length ? '' : ' disabled') + '>Ongeza</button></div></div>' +
      (available.length ? '' : '<p class="small text-secondary mt-2 mb-0">Hakuna mwanafunzi mwingine anayepatikana kwa group hili.</p>') +
      '</section><section><h3 class="section-title">Wanachama (' + members.length + ')</h3>' +
      (memberCards || emptyState('♙', 'Hakuna wanachama', 'Ongeza mwanafunzi kupitia sehemu iliyo juu.')) + '</section>';
  }

  async function renderStudentPlatformGroups() {
    const data = await api('/api/groups');
    const groups = data.groups || [];
    const cards = groups.map((group) =>
      '<button type="button" class="data-card text-start w-100" data-action="open-platform-group" data-group="' +
      escapeHtml(group.id) + '">' +
      '<div class="d-flex justify-content-between align-items-center gap-2"><h3 class="mb-1">' +
      userText(group.name) + '</h3><span class="badge bg-success">Fungua</span></div>' +
      '<div class="data-meta">' + userText(group.course_code || 'Chuo kizima') +
      ' · ' + escapeHtml(group.member_count) + ' wanachama · ' +
      escapeHtml(group.report_count) + ' taarifa</div>' +
      (group.description ? '<p class="data-description mb-0 mt-2">' + userText(group.description) + '</p>' : '') +
      '</button>'
    ).join('');
    document.getElementById('main-content').innerHTML =
      heading('Groups za chuo', 'Taarifa za lost and found zinazosambazwa kwenye makundi yako.') +
      (cards || emptyState('▦', 'Bado hujaunganishwa na group', 'Msimamizi ataweka groups kulingana na course yako.'));
  }

  async function renderStudentPlatformGroupReports(groupId) {
    const data = await api('/api/groups/' + encodeURIComponent(groupId) + '/reports');
    const reports = data.reports || [];
    document.getElementById('main-content').innerHTML =
      heading(data.group.name, 'Ripoti zilizoshirikishwa kwenye group hili.',
        '<button class="btn btn-sm btn-outline-secondary" data-action="navigate" data-tab="groups">Rudi kwenye groups</button>', true) +
      '<div class="alert alert-info small">Taarifa hizi ni za kuonekana kwa wanachama. Siri za umiliki na maelezo ya ndani ya uhakiki hayajumuishwi.</div>' +
      (reports.length ? reports.map((report) =>
        '<article class="data-card"><div class="d-flex justify-content-between gap-2"><h3>' +
        userText(report.item_name) + '</h3>' + pill(report.status) + '</div>' +
        '<div class="data-meta">' + userText(report.reference_code) + ' · ' +
        (report.report_type === 'lost' ? 'Kimepotea' : 'Kimepatikana') + ' · ' +
        userText(report.location) + ' · ' + userText(report.incident_date) + '</div>' +
        '<p class="data-description mt-2">' + userText(report.description) + '</p></article>'
      ).join('') : emptyState('▤', 'Hakuna ripoti bado', 'Ripoti mpya zikishawasilishwa zitaonekana hapa.'));
  }

  async function renderAdminWhatsAppReports() {
    const [data, groupData] = await Promise.all([
      api('/api/admin/whatsapp/reports'),
      api('/api/admin/whatsapp/groups')
    ]);
    const reports = data.reports || [];
    const groups = groupData.groups || [];

    const groupCards = groups.map((group) =>
      '<article class="data-card d-flex flex-wrap justify-content-between align-items-center gap-2">' +
      '<div><h3 class="mb-1">' + escapeHtml(group.name) + '</h3>' +
      '<div class="data-meta">' + escapeHtml(group.description || 'Hakuna maelezo') +
      ' · Imeongezwa na ' + escapeHtml(group.created_by) + '</div></div>' +
      '<button type="button" class="btn btn-sm btn-outline-danger" data-action="delete-whatsapp-group" data-group="' +
      escapeHtml(group.id) + '" data-name="' + escapeHtml(group.name) + '">Ondoa group</button></article>'
    ).join('');

    const groupOptions = '<option value="">Chagua WhatsApp group</option>' +
      groups.map((group) => '<option value="' + escapeHtml(group.id) + '">' +
        escapeHtml(group.name) + '</option>').join('');

    const reportCards = reports.map((report) => {
      const encodedMessage = encodeURIComponent(report.whatsapp_message || '');
      return '<article class="data-card"><div class="data-card-head"><div><h3>' +
        escapeHtml(report.item_name) + '</h3><div class="data-meta">' +
        escapeHtml(report.reference_code) + ' · ' +
        (report.report_type === 'lost' ? 'Kimepotea' : 'Kimepatikana') +
        '</div></div></div><div class="data-meta mb-2">' + escapeHtml(report.location) + ' · ' +
        escapeHtml(report.incident_date) + '</div>' +
        '<div class="small text-secondary mb-2">Imerekodiwa kushirikishwa: ' +
        escapeHtml(report.share_count) + ' group' +
        (report.shared_groups ? ' · ' + escapeHtml(report.shared_groups) : '') + '</div>' +
        '<div class="d-flex flex-wrap gap-2 mb-2">' +
        '<button type="button" class="btn btn-sm btn-outline-success" data-action="copy-whatsapp" data-message="' +
        escapeHtml(encodedMessage) + '">Nakili ujumbe</button>' +
        '<button type="button" class="btn btn-sm btn-success" data-action="open-whatsapp" data-url="' +
        escapeHtml(report.whatsapp_share_url) + '">Fungua WhatsApp</button></div>' +
        (groups.length ? '<div class="d-flex flex-wrap gap-2"><select class="form-select form-select-sm" style="max-width:280px" id="whatsapp-group-' +
          escapeHtml(report.id) + '">' + groupOptions + '</select>' +
          '<button type="button" class="btn btn-sm btn-outline-primary" data-action="record-whatsapp-share" data-report="' +
          escapeHtml(report.id) + '">Rekodi usambazaji</button></div>' :
          '<div class="small text-warning">Ongeza WhatsApp group kwanza ili uweze kurekodi usambazaji.</div>') +
        '</article>';
    }).join('');

    document.getElementById('main-content').innerHTML =
      heading('Usimamizi wa WhatsApp groups', 'Sajili groups za RUCU utakazotumia kusambaza taarifa.') +
      '<div class="alert alert-info small">Hapa unasajili groups zilizokwisha tengenezwa ndani ya WhatsApp. Kutengeneza au kufuta group halisi kunafanyika WhatsApp; mfumo unasimamia orodha na historia ya usambazaji pekee.</div>' +
      '<section class="panel mb-4"><h3>Ongeza WhatsApp group</h3>' +
      '<div class="row g-2"><div class="col-md-5"><label class="form-label" for="whatsapp-new-group-name">Jina la group</label>' +
      '<input class="form-control" id="whatsapp-new-group-name" maxlength="120" placeholder="Mfano: RUCU Lost & Found - BCS"></div>' +
      '<div class="col-md-5"><label class="form-label" for="whatsapp-new-group-description">Maelezo (si lazima)</label>' +
      '<input class="form-control" id="whatsapp-new-group-description" maxlength="500" placeholder="Mfano: Wanachuo wa BCS"></div>' +
      '<div class="col-md-2 d-flex align-items-end"><button type="button" class="btn btn-primary w-100" data-action="create-whatsapp-group">Ongeza</button></div></div></section>' +
      '<section class="mb-4"><div class="d-flex justify-content-between align-items-center mb-2"><h3>Groups zilizosajiliwa (' +
      groups.length + ')</h3><button type="button" class="btn btn-sm btn-outline-secondary" data-action="reload-tab">Onyesha upya</button></div>' +
      (groupCards || emptyState('◉', 'Hakuna group bado', 'Tumia fomu hapo juu kusajili WhatsApp group ya kwanza.')) +
      '</section><section><h3>Shiriki taarifa za ripoti</h3>' +
      '<p class="data-meta">Chagua group uliloshirikisha baada ya kutuma ujumbe kupitia WhatsApp.</p>' +
      (reportCards ? '<div class="panel">' + reportCards + '</div>' :
        emptyState('◉', 'Hakuna ripoti za kushiriki', 'Ripoti mpya zitaonekana hapa baada ya kuwasilishwa.'));
  }

  async function renderAnnouncements() {
    const data = await api('/api/announcements');
    const items = data.announcements || [];
    document.getElementById('main-content').innerHTML = heading('Matangazo ya chuo', 'Taarifa za mfumo na matangazo yanayolenga course yako.') +
      (items.length ? '<div class="panel">' + items.map((item) =>
        '<article class="data-card"><div class="data-card-head"><div><h3>' + userText(item.title) +
        '</h3><div class="data-meta">' + userText(item.course_code || 'Chuo kizima') + ' · ' +
        userText(item.author_name || 'Uongozi') + '</div></div><span class="data-meta">' +
        escapeHtml(dateLabel(item.created_at)) + '</span></div><div class="data-description">' +
        userText(item.message).replace(/\\n/g, '<br>') + '</div></article>'
      ).join('') + '</div>' : emptyState('▣', 'Hakuna matangazo bado', 'Matangazo mapya yataonekana hapa.'));
  }

  async function renderAdminAnnouncements() {
    const [courses, announcements] = await Promise.all([api('/api/courses'), api('/api/announcements')]);
    const options = (courses.courses || []).map((course) =>
      '<option value="' + escapeHtml(course.id) + '">' + escapeHtml(course.code + ' — ' + course.name) + '</option>'
    ).join('');
    document.getElementById('main-content').innerHTML = heading('Matangazo ya chuo', 'Chapisha taarifa kwa chuo kizima au course maalum.') +
      '<form id="course-form" class="panel mb-3"><h2 class="section-title">Ongeza course</h2><div class="row g-3"><div class="col-md-3"><label class="form-label" for="course-code">Course code</label><input class="form-control" id="course-code" name="code" required maxlength="30" placeholder="BCS"></div><div class="col-md-5"><label class="form-label" for="course-name">Jina la course / programme</label><input class="form-control" id="course-name" name="name" required maxlength="150"></div><div class="col-md-4"><label class="form-label" for="course-faculty">Faculty / School (hiari)</label><input class="form-control" id="course-faculty" name="faculty" maxlength="150"></div></div><button class="btn btn-outline-success mt-3" type="submit">Ongeza course</button></form>' +
      '<form id="announcement-form" class="panel mb-4"><div class="mb-3"><label class="form-label" for="announcement-title">Kichwa cha tangazo</label><input class="form-control" id="announcement-title" name="title" required minlength="3" maxlength="150"></div>' +
      '<div class="mb-3"><label class="form-label" for="announcement-course">Walengwa</label><select class="form-select" id="announcement-course" name="course_id"><option value="">Chuo kizima</option>' + options + '</select></div>' +
      '<div class="mb-3"><label class="form-label" for="announcement-message">Ujumbe</label><textarea class="form-control" id="announcement-message" name="message" rows="4" required minlength="5" maxlength="5000"></textarea></div>' +
      '<button class="btn btn-success" type="submit">Chapisha tangazo</button></form>' +
      '<h2 class="section-title">Matangazo yaliyopita</h2>' +
      ((announcements.announcements || []).length ? '<div class="panel">' + announcements.announcements.map((item) =>
        '<article class="data-card"><div class="data-card-head"><div><h3>' + escapeHtml(item.title) +
        '</h3><div class="data-meta">' + escapeHtml(item.course_code || 'Chuo kizima') + '</div></div><span class="data-meta">' +
        escapeHtml(dateLabel(item.created_at)) + '</span></div><div class="data-description">' + escapeHtml(item.message) + '</div></article>'
      ).join('') + '</div>' : emptyState('▣', 'Bado hakuna matangazo', 'Tangazo utakalochapisha litaonekana hapa.'));
  }

  async function renderNotifications() {
    const data = await api('/api/notifications');
    state.cache.unread = data.unread_count || 0;
    renderNav();
    document.getElementById('main-content').innerHTML = heading('Taarifa zako', 'Ujumbe kuhusu ripoti, claims na hatua za mfumo.',
      data.unread_count ? '<button class="btn btn-outline-success" data-action="read-all">Soma zote</button>' : '') +
      (data.notifications.length ? '<div class="panel">' + data.notifications.map((item) =>
        '<div class="notification-item ' + (item.read_at ? 'read' : '') + '"><span class="notification-dot"></span><div class="flex-grow-1"><div class="notification-title">' +
        escapeHtml(item.title) + '</div><div class="notification-message">' + escapeHtml(item.message) +
        '</div><div class="notification-time">' + dateLabel(item.created_at) + '</div>' +
        (['possible_match', 'possible_match_admin', 'match_under_review', 'match_confirmed'].includes(item.event_type) ? '<button class="btn btn-sm btn-success mt-2" data-action="open-match-notification" data-notification="' +
          escapeHtml(item.id) + '">Angalia ulinganifu</button>' : '') +
         (state.user.role === 'admin' && ['claim_submitted', 'claimant_response'].includes(item.event_type) && item.related_claim_id
           ? '<button class="btn btn-sm btn-success mt-2 ms-2" data-action="open-claim-notification" data-notification="' + escapeHtml(item.id) + '" data-claim="' + escapeHtml(item.related_claim_id) + '">Kagua claim</button>'
           : '') + '</div>' +
        (!item.read_at ? '<button class="btn btn-sm btn-outline-secondary align-self-center" data-action="read-notification" data-notification="' +
          escapeHtml(item.id) + '">Soma</button>' : '') + '</div>'
      ).join('') + '</div>' : emptyState('♧', 'Hakuna taarifa bado', 'Ukipata taarifa mpya zitaonekana hapa.'));
  }

  async function handleSubmit(event) {
    const form = event.target;
    if (form.id === 'auth-form') {
      event.preventDefault();
      const formData = new FormData(form);
      const mode = form.querySelector('[name="full_name"]') ? 'register' : 'login';
      const body = Object.fromEntries(formData.entries());
      const button = form.querySelector('button[type="submit"]');
      const feedback = document.getElementById('auth-feedback');
      button.disabled = true; button.textContent = 'Inatuma...'; feedback.textContent = '';
      try {
        if (mode === 'register') {
          await api('/api/auth/register', { method: 'POST', body });
          toast('Usajili umepokelewa. Subiri akaunti iidhinishwe.');
          renderAuth('login');
        } else {
          const data = await api('/api/auth/login', { method: 'POST', body });
          state.user = data.user;
          state.csrf = data.csrf_token;
          renderShell();
        }
      } catch (error) {
        feedback.textContent = error.message;
        button.disabled = false;
        button.textContent = mode === 'login' ? 'Ingia kwenye akaunti' : 'Tuma usajili';
      }
      return;
    }
    if (form.id === 'matching-settings-form') {
      event.preventDefault();
      const values = Object.fromEntries(new FormData(form).entries());
      const weightKeys = [
        'category_base', 'item_name', 'brand_model', 'colour', 'distinctive_features',
        'description', 'location', 'incident_date', 'approximate_time'
      ];
      const body = {
        minimum_score: Number(values.minimum_score),
        candidate_window_days: Number(values.candidate_window_days),
        candidate_limit: Number(values.candidate_limit),
        weights: Object.fromEntries(weightKeys.map((key) => [key, Number(values['weight_' + key])]))
      };
      const button = form.querySelector('button[type="submit"]');
      button.disabled = true;
      button.textContent = 'Inahifadhi...';
      try {
        await api('/api/admin/settings/matching', { method: 'PATCH', body });
        toast('Mipangilio ya Matching Engine imehifadhiwa.');
        await renderMatchingSettings();
      } catch (error) {
        toast(error.message, 'error');
        button.disabled = false;
        button.textContent = 'Hifadhi mipangilio';
      }
      return;
    }
    if (form.id === 'course-form') {
      event.preventDefault();
      const body = Object.fromEntries(new FormData(form).entries());
      body.faculty = body.faculty || null;
      const button = form.querySelector('button[type="submit"]');
      button.disabled = true; button.textContent = 'Inaongeza...';
      try {
        await api('/api/courses', { method: 'POST', body });
        toast('Course imeongezwa. Wanachuo wanaweza kuichagua wakati wa usajili.');
        loadTab('announcements');
      } catch (error) {
        toast(error.message, 'error');
        button.disabled = false; button.textContent = 'Ongeza course';
      }
      return;
    }
    if (form.id === 'announcement-form') {
      event.preventDefault();
      const body = Object.fromEntries(new FormData(form).entries());
      body.course_id = body.course_id || null;
      const button = form.querySelector('button[type="submit"]');
      button.disabled = true; button.textContent = 'Inachapisha...';
      try {
        const result = await api('/api/announcements', { method: 'POST', body });
        toast('Tangazo limechapishwa. Notifications zimetumwa kwa wanachuo ' + result.notifications_sent + '.');
        loadTab('announcements');
      } catch (error) {
        toast(error.message, 'error');
        button.disabled = false; button.textContent = 'Chapisha tangazo';
      }
      return;
    }
    if (form.id === 'report-form') {
      event.preventDefault();
      const formData = new FormData(form);
      const images = formData.getAll('image').filter((file) => file instanceof File && file.size > 0);
      const body = Object.fromEntries(formData.entries());
      delete body.image;
      if (images.length > 3) { toast('Unaweza kuambatanisha picha zisizozidi 3.', 'error'); return; }
      const invalidImage = images.find((file) => !['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 5 * 1024 * 1024);
      if (invalidImage) { toast('Kila picha iwe JPG, PNG au WEBP na isizidi MB 5.', 'error'); return; }
      body.category_id = Number(body.category_id);
      body.colour ||= null; body.brand_model ||= null; body.distinctive_features ||= null;
      body.approximate_time ||= null; body.ownership_clue ||= null; body.custody_location ||= null;
      const button = form.querySelector('button[type="submit"]');
      button.disabled = true; button.textContent = 'Inahifadhi...';
      try {
        const reportId = body.report_id;
        delete body.report_id;
        if (reportId) delete body.report_type;
        const data = reportId
          ? await api('/api/reports/' + encodeURIComponent(reportId), { method: 'PATCH', body })
          : await api('/api/reports', { method: 'POST', body });
        if (!reportId && data.whatsapp_share_url) showWhatsAppShare(data.whatsapp_share_url);
        if (images.length) {
          const failures = [];
          for (const image of images) {
            try { await uploadReportImage(reportId || data.id, image); }
            catch (uploadError) { failures.push(image.name + ': ' + uploadError.message); }
          }
          if (failures.length) {
            toast('Ripoti imehifadhiwa (' + data.reference_code + '). Picha ' +
              (images.length - failures.length) + '/' + images.length + ' zimepakiwa. ' + failures.join(' | '), 'error');
          } else {
            toast(reportId ? 'Ripoti imesasishwa; picha mpya zimeambatanishwa.' : 'Ripoti na picha ' + images.length + ' zimepokelewa. Reference: ' + data.reference_code);
          }
        } else {
          toast(reportId ? 'Mabadiliko yamehifadhiwa na matching imefanyiwa tathmini upya.' : 'Ripoti imepokelewa. Reference: ' + data.reference_code);
        }
        state.cache = {};
        loadTab('reports');
      } catch (error) {
        toast(error.message, 'error');
        button.disabled = false; button.textContent = reportId ? 'Hifadhi mabadiliko' : 'Tuma ripoti';
      }
      return;
    }
    if (form.id === 'report-status-form') {
      event.preventDefault();
      const body = Object.fromEntries(new FormData(form).entries());
      const id = body.report_id; delete body.report_id;
      try {
        await api('/api/officer/reports/' + encodeURIComponent(id) + '/status', { method: 'PATCH', body });
        toast('Hali ya ripoti imebadilishwa.');
        loadTab('reports');
      } catch (error) { toast(error.message, 'error'); }
    }
  }

  async function handleClick(event) {
    const control = event.target.closest('[data-action]');
    if (!control) return;
    const action = control.dataset.action;
    try {
      if (action === 'auth-mode') { renderAuth(control.dataset.mode); return; }
      if (action === 'landing-auth') { renderAuth(control.dataset.mode); return; }
      if (action === 'set-theme') { setTheme(control.dataset.themeChoice); return; }
      if (action === 'set-language') { setLanguage(control.dataset.languageChoice); return; }
      if (action === 'navigate') {
        document.querySelector('.sidebar')?.classList.remove('nav-open');
        document.querySelector('[data-action="toggle-nav"]')?.setAttribute('aria-expanded', 'false');
        loadTab(control.dataset.tab); return;
      }
      if (action === 'toggle-nav') {
        const sidebar = document.querySelector('.sidebar');
        const open = sidebar?.classList.toggle('nav-open') || false;
        control.setAttribute('aria-expanded', String(open)); return;
      }
      if (action === 'reload-tab') { loadTab(state.tab); return; }
      if (action === 'logout') {
        await api('/api/auth/logout', { method: 'POST', body: {} });
        state.user = null; state.csrf = null; state.cache = {};
        renderLanding(); toast('Umetoka kwenye akaunti.'); return;
      }
      if (action === 'open-claim') {
        if (!window.confirm('Unataka kuwasilisha claim kwa match hii? Msimamizi atahakikisha umiliki wako.')) return;
        await api('/api/claims', { method: 'POST', body: { match_id: Number(control.dataset.match) } });
        toast('Claim imetumwa kwa msimamizi.');
        loadTab('claims'); return;
      }
      if (action === 'claim-response') {
        const id = control.dataset.claim;
        const message = document.getElementById('claim-response-' + id)?.value || '';
        await api('/api/claims/' + encodeURIComponent(id) + '/response', { method: 'PATCH', body: { message } });
        toast('Jibu lako limetumwa kwa Msimamizi.'); loadTab('claims'); return;
      }

      if (action === 'copy-whatsapp') {
        const message = decodeURIComponent(control.dataset.message || '');
        if (navigator.clipboard && window.isSecureContext) {
          await navigator.clipboard.writeText(message);
        } else {
          const field = document.createElement('textarea');
          field.value = message;
          field.style.position = 'fixed';
          field.style.opacity = '0';
          document.body.appendChild(field);
          field.select();
          const copied = document.execCommand('copy');
          field.remove();
          if (!copied) throw new Error('Ujumbe haujanakiliwa. Jaribu tena.');
        }
        toast('Ujumbe umenakiliwa. Unaweza kuupaste WhatsApp.');
        return;
      }
      if (action === 'create-platform-group') {
        const name = document.getElementById('platform-group-name')?.value?.trim() || '';
        const description = document.getElementById('platform-group-description')?.value?.trim() || '';
        const courseId = document.getElementById('platform-group-course')?.value || '';
        if (!name) throw new Error('Andika jina la group.');
        await api('/api/admin/groups', {
          method: 'POST',
          body: { name, description, course_id: courseId || null }
        });
        toast('Group la mfumo limeundwa.');
        loadTab('groups');
        return;
      }
      if (action === 'delete-platform-group') {
        const groupName = control.dataset.name || 'group hili';
        if (!window.confirm('Una uhakika unataka kufuta group "' + groupName + '"? Ripoti kuu hazitafutwa.')) return;
        await api('/api/admin/groups/' + encodeURIComponent(control.dataset.group), { method: 'DELETE' });
        toast('Group limefutwa.');
        loadTab('groups');
        return;
      }
      if (action === 'open-platform-group') {
        await renderStudentPlatformGroupReports(control.dataset.group);
        return;
      }
      if (action === 'manage-platform-group-members') {
        await renderAdminPlatformGroupMembers(control.dataset.group);
        return;
      }
      if (action === 'add-platform-group-member') {
        const userId = document.getElementById('platform-group-add-student')?.value || '';
        if (!userId) throw new Error('Chagua mwanafunzi kwanza.');
        await api('/api/admin/groups/' + encodeURIComponent(control.dataset.group) + '/members', {
          method: 'POST', body: { user_id: Number(userId) }
        });
        toast('Mwanafunzi ameongezwa kwenye group.');
        await renderAdminPlatformGroupMembers(control.dataset.group);
        return;
      }
      if (action === 'remove-platform-group-member') {
        if (!window.confirm('Unataka kumtoa ' + (control.dataset.name || 'mwanafunzi huyu') + ' kwenye group?')) return;
        await api('/api/admin/groups/' + encodeURIComponent(control.dataset.group) + '/members/' +
          encodeURIComponent(control.dataset.user), { method: 'DELETE' });
        toast('Mwanafunzi ameondolewa kwenye group.');
        await renderAdminPlatformGroupMembers(control.dataset.group);
        return;
      }
      if (action === 'create-whatsapp-group') {
        const name = document.getElementById('whatsapp-new-group-name')?.value?.trim() || '';
        const description = document.getElementById('whatsapp-new-group-description')?.value?.trim() || '';
        if (!name) throw new Error('Andika jina la WhatsApp group.');
        await api('/api/admin/whatsapp/groups', {
          method: 'POST',
          body: { name, description }
        });
        toast('WhatsApp group limesajiliwa.');
        loadTab('whatsapp');
        return;
      }
      if (action === 'delete-whatsapp-group') {
        const groupName = control.dataset.name || 'group hili';
        if (!window.confirm('Una uhakika unataka kuondoa "' + groupName + '" kwenye orodha ya mfumo? Historia ya usambazaji iliyopita itabaki.')) return;
        await api('/api/admin/whatsapp/groups/' + encodeURIComponent(control.dataset.group), {
          method: 'DELETE'
        });
        toast('Group limeondolewa kwenye orodha.');
        loadTab('whatsapp');
        return;
      }
      if (action === 'record-whatsapp-share') {
        const reportId = Number(control.dataset.report);
        const groupId = Number(document.getElementById('whatsapp-group-' + reportId)?.value || 0);
        if (!groupId) throw new Error('Chagua WhatsApp group kwanza.');
        await api('/api/admin/whatsapp/shares', {
          method: 'POST',
          body: { report_id: reportId, group_id: groupId }
        });
        toast('Usambazaji umeongezwa kwenye historia.');
        loadTab('whatsapp');
        return;
      }
      if (action === 'open-whatsapp') {
        const url = control.dataset.url || '';
        if (!url.startsWith('https://wa.me/?text=')) throw new Error('WhatsApp link si sahihi.');
        window.open(url, '_blank', 'noopener,noreferrer');
        return;
      }
      if (action === 'report-detail') { await showReportDetail(control.dataset.report); return; }
      if (action === 'edit-report') {
        const report = (state.cache.reports || []).find((item) => String(item.id) === String(control.dataset.report));
        if (!report) { toast('Tafadhali fungua upya orodha ya ripoti.', 'error'); return; }
        await renderReportForm(report); return;
      }
      if (action === 'claim-detail') { await showClaimDetail(control.dataset.claim); return; }
      if (action === 'claim-decision') {
        const id = control.dataset.claim, status = control.dataset.status;
        const reason = document.getElementById('decision-reason')?.value?.trim() || '';
        if (status !== 'approved' && !reason) { toast('Andika sababu au maelekezo kwanza.', 'error'); return; }
        if (!window.confirm('Unathibitisha uamuzi huu wa claim?')) return;
        await api('/api/officer/claims/' + encodeURIComponent(id) + '/decision', {
          method: 'PATCH', body: { status, decision_reason: reason || null }
        });
        toast('Uamuzi umehifadhiwa.'); loadTab('claims'); return;
      }
      if (action === 'handover') {
        if (!window.confirm('Thibitisha kuwa kitu kimekabidhiwa moja kwa moja kwa mmiliki?')) return;
        const notes = document.getElementById('handover-notes')?.value || '';
        await api('/api/officer/claims/' + encodeURIComponent(control.dataset.claim) + '/handover', {
          method: 'POST', body: { notes: notes || null }
        });
        toast('Makabidhiano yamehifadhiwa.'); loadTab('claims'); return;
      }
      if (action === 'review-match') {
        if (!window.confirm('Unataka kuweka match hii kwenye ukaguzi wa msimamizi?')) return;
        await api('/api/officer/matches/' + encodeURIComponent(control.dataset.match) + '/review', {
          method: 'PATCH',
          body: {}
        });
        toast('Match imewekwa kwenye ukaguzi. Mwanafunzi amearifiwa.');
        await loadTab('matches');
        return;
      }
      if (action === 'decide-match') {
        const matchId = control.dataset.match;
        const decision = control.dataset.decision;
        const reason = document.getElementById('match-decision-reason-' + matchId)?.value?.trim() || '';
        if (decision === 'dismissed' && reason.length < 5) {
          toast('Eleza sababu ya kukataa match kwa angalau herufi 5.', 'error');
          return;
        }
        const prompt = decision === 'confirmed'
          ? 'Unathibitisha kuwa taarifa hizi zina ulinganifu unaostahili kuruhusu claim?'
          : 'Unakataa match hii na kumtumia mwanafunzi sababu uliyoandika?';
        if (!window.confirm(prompt)) return;
        await api('/api/officer/matches/' + encodeURIComponent(matchId) + '/decision', {
          method: 'PATCH',
          body: { decision, reason: reason || null }
        });
        toast(decision === 'confirmed' ? 'Match imethibitishwa; mwanafunzi amearifiwa.' : 'Match imekataliwa; mwanafunzi amearifiwa.');
        await loadTab('matches');
        return;
      }
      if (action === 'open-claim-notification') {
        if (control.dataset.notification) {
          await api('/api/notifications/' + encodeURIComponent(control.dataset.notification) + '/read', { method: 'PATCH', body: {} });
        }
        await showClaimDetail(control.dataset.claim);
        return;
      }
      if (action === 'open-match-notification') {
        if (control.dataset.notification) {
          await api('/api/notifications/' + encodeURIComponent(control.dataset.notification) + '/read', { method: 'PATCH', body: {} });
        }
        await loadTab('matches');
        return;
      }
      if (action === 'read-notification') {
        await api('/api/notifications/' + encodeURIComponent(control.dataset.notification) + '/read', { method: 'PATCH', body: {} });
        loadTab('notifications'); return;
      }
      if (action === 'read-all') {
        await api('/api/notifications/read-all', { method: 'PATCH', body: {} });
        toast('Taarifa zote zimewekewa alama ya kusomwa.'); loadTab('notifications'); return;
      }
      if (action === 'approve-user') {
        const id = control.dataset.user;
        const role = 'student';
        await api('/api/admin/users/' + encodeURIComponent(id) + '/status', {
          method: 'PATCH',
          body: { account_status: 'active', role }
        });
        toast('Akaunti ya mwanafunzi imeidhinishwa.');
        loadTab('pending'); return;
      }
    } catch (error) {
      toast(error.message, 'error');
    }
  }

  async function boot() {
    try {
      const data = await api('/api/auth/me');
      state.user = data.user;
      await ensureCsrf();
      renderShell();
    } catch (error) {
      renderLanding();
    }
  }

  if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
      navigator.serviceWorker.register('/service-worker.js').catch((error) => {
        console.warn('Service worker registration failed:', error);
      });
    });
  }

  document.documentElement.lang = currentLanguage === 'en' ? 'en' : 'sw';
  const languageObserver = new MutationObserver((records) => {
    records.forEach((record) => {
      if (record.type === 'characterData') translateInterface(record.target.parentElement);
      else record.addedNodes.forEach((node) => { if (node.nodeType === Node.ELEMENT_NODE) translateInterface(node); });
    });
  });
  languageObserver.observe(app, { childList: true, subtree: true, characterData: true });
  languageObserver.observe(toastRegion, { childList: true, subtree: true, characterData: true });
  app.addEventListener('click', handleClick);
  app.addEventListener('submit', handleSubmit);
  app.addEventListener('input', (event) => {
    const key = event.target.dataset.filterSearch;
    if (key) applyListFilters(key);
  });
  app.addEventListener('change', (event) => {
    if (event.target.id === 'report-type') updateReportTypeFields();
    const key = event.target.dataset.filterStatus || event.target.dataset.filterType;
    if (key) applyListFilters(key);
    if (event.target.id === 'report-image') {
      const files = [...event.target.files];
      const feedback = document.getElementById('report-image-feedback');
      if (feedback) feedback.textContent = files.length > 3
        ? 'Umechagua picha zaidi ya 3. Tafadhali chagua zisizozidi 3.'
        : files.length + ' picha zimechaguliwa.';
    }
  });
  translateInterface(app);
  boot();
})();
