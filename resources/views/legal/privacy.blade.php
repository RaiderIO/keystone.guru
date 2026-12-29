@extends('layouts.sitepage', ['showLegalModal' => false, 'title' => __('view_legal.privacy.title')])

@section('linkpreview')
    @include('common.general.linkpreview', [
        'title' => __('view_legal.privacy.title'),
        'description' => __('view_legal.privacy.linkpreview_description'),
    ])
@endsection

@section('header-title', __('view_legal.privacy.header'))

@section('content')
    <p>Effective date: December 28, 2026</p>

    <p>Keystone Guru ("us", "we", or "our") operates the https://keystone.guru/ website (the "Service"). Keystone Guru has
        been part of Raider.IO since July 2023.</p>

    <p>This page informs you of our policies regarding the collection, use, and disclosure of personal data when you use
        our
        Service and the choices you have associated with that data. This Privacy Policy for Keystone Guru is powered by
        <a
            href="https://www.freeprivacypolicy.com/free-privacy-policy-generator.php">FreePrivacyPolicy.com</a>.
    </p>

    <p>We use your data to provide and improve the Service. By using the Service, you agree to the collection and use of
        information in accordance with this policy. Unless otherwise defined in this Privacy Policy, terms used in this
        Privacy Policy have the same meanings as in our Terms and Conditions, accessible from https://keystone.guru/</p>


    <h2>Information Collection And Use</h2>

    <p>We collect several different types of information for various purposes to provide and improve our Service to
        you.</p>

    <h3>Types of Data Collected</h3>

    <h4>Personal Data</h4>

    <p>While using our Service, we may ask you to provide us with certain personally identifiable information that can
        be
        used to contact or identify you ("Personal Data"). Personally identifiable information may include, but is not
        limited to:</p>

    <ul>
        <li>Email address</li>
        <li>Cookies and Usage Data</li>
    </ul>

    <h4>Usage Data</h4>

    <p>We may also collect information how the Service is accessed and used ("Usage Data"). This Usage Data may include
        information such as your computer's Internet Protocol address (e.g. IP address), browser type, browser version,
        the
        pages of our Service that you visit, the time and date of your visit, the time spent on those pages, unique
        device
        identifiers and other diagnostic data.</p>
    <p>From December 28, 2026, when you are logged in, we also count how often you view each dungeon and its routes per
        week, and how many different routes that were. We only use these counts to show you a yearly recap. They do not
        say which routes you viewed, and we delete them after {{ config('keystoneguru.page_views.dungeon_view_weeks.retention_months') }}
        months. You can opt out on the privacy tab of your profile, which also deletes the counts we already have.
        Deleting your account deletes them too.</p>

    <h4>Battle.net Account and Characters</h4>
    <p>If you link your Battle.net account on your profile, we store your Battle.net account ID and BattleTag, the region
        you linked through, the permission you gave, and when you linked it. For each of your World of Warcraft characters
        we store its Blizzard ID, name, realm, region, class, race, faction and level. We read these from Blizzard only
        when you link or refresh, and we do not store the access token Blizzard gives us for it.</p>
    <p>After linking and once a day, or every 4 hours if you support us on Patreon, we look up the Mythic+ runs and
        score of each linked character near the level cap at Raider.IO, which Keystone Guru is part of, by its name,
        realm and region. If Raider.IO does not have the character yet, or its data is old,
        it may add or update the character on its own site. We store the highest key it timed in each dungeon and
        season, and when, and its score in each season.</p>
    <p>Others only see a character if you choose to show it publicly. You can show one. Your creator card and profile can
        then show its name, class color and highest timed key of the season, with a link to its Raider.IO profile. Your
        routes can show the highest key it timed in the dungeon that season, if that is at least the route's lowest key
        level, with the same link. Its Raider.IO score of this season, or of last season when a season
        has just started, can show next to your name in all of these places.</p>
    <p>We show nothing about your other characters, and they do not count for your routes. If you show no character, or
        hide the one you showed, your routes do not show a timed key or a score.</p>
    <p>Linking is optional: unlinking your Battle.net account, or deleting your Keystone Guru account, permanently
        deletes all of this. If somebody else links the same Battle.net account, it moves to them.</p>

    <h4>Tracking & Cookies Data</h4>
    <p>We use cookies and similar tracking technologies to track the activity on our Service and hold certain
        information.</p>
    <p>Cookies are files with small amount of data which may include an anonymous unique identifier. Cookies are sent to
        your browser from a website and stored on your device. Tracking technologies also used are beacons, tags, and
        scripts to collect and track information and to improve and analyze our Service.</p>
    <p>You can instruct your browser to refuse all cookies or to indicate when a cookie is being sent. However, if you
        do
        not accept cookies, you may not be able to use some portions of our Service.</p>
    <p>Examples of Cookies we use:</p>
    <ul>
        <li><strong>Session Cookies.</strong> We use Session Cookies to operate our Service.</li>
        <li><strong>Preference Cookies.</strong> We use Preference Cookies to remember your preferences and various
            settings.
        </li>
        <li><strong>Security Cookies.</strong> We use Security Cookies for security purposes.</li>
    </ul>

    <h2>Use of Data</h2>

    <p>Keystone Guru uses the collected data for various purposes:</p>
    <ul>
        <li>To provide and maintain the Service</li>
        <li>To notify you about changes to our Service</li>
        <li>To allow you to participate in interactive features of our Service when you choose to do so</li>
        <li>To provide customer care and support</li>
        <li>To provide analysis or valuable information so that we can improve the Service</li>
        <li>To monitor the usage of the Service</li>
        <li>To detect, prevent and address technical issues</li>
    </ul>

    <h2>Transfer Of Data</h2>
    <p>Your information, including Personal Data, may be transferred to — and maintained on — computers located outside
        of
        your state, province, country or other governmental jurisdiction where the data protection laws may differ than
        those from your jurisdiction.</p>
    <p>If you are located outside Netherlands and choose to provide information to us, please note that we transfer the
        data, including Personal Data, to Netherlands and process it there.</p>
    <p>Your consent to this Privacy Policy followed by your submission of such information represents your agreement to
        that
        transfer.</p>
    <p>Keystone Guru will take all steps reasonably necessary to ensure that your data is treated securely and in
        accordance
        with this Privacy Policy and no transfer of your Personal Data will take place to an organization or a country
        unless there are adequate controls in place including the security of your data and other personal
        information.</p>

    <h2>Disclosure Of Data</h2>

    <h3>Legal Requirements</h3>
    <p>Keystone Guru may disclose your Personal Data in the good faith belief that such action is necessary to:</p>
    <ul>
        <li>To comply with a legal obligation</li>
        <li>To protect and defend the rights or property of Keystone Guru</li>
        <li>To prevent or investigate possible wrongdoing in connection with the Service</li>
        <li>To protect the personal safety of users of the Service or the public</li>
        <li>To protect against legal liability</li>
    </ul>

    <h2>Security Of Data</h2>
    <p>The security of your data is important to us, but remember that no method of transmission over the Internet, or
        method of electronic storage is 100% secure. While we strive to use commercially acceptable means to protect
        your
        Personal Data, we cannot guarantee its absolute security.</p>

    <h2>Service Providers</h2>
    <p>We may employ third party companies and individuals to facilitate our Service ("Service Providers"), to provide
        the
        Service on our behalf, to perform Service-related services or to assist us in analyzing how our Service is
        used.</p>
    <p>These third parties have access to your Personal Data only to perform these tasks on our behalf and are obligated
        not
        to disclose or use it for any other purpose.</p>


    <h3>Ads and Analytics Services Provided by Others</h3>
    <p>Ads appearing on any of our Services may be delivered by advertising networks. Other parties may also provide
        analytics
        services via our Services. These ad networks and analytics providers may set tracking technologies (like
        cookies) to
        collect information about your use of our Services and across other websites and online services. These
        technologies
        allow these third parties to recognize your device to compile information about you or others who use your
        device.</p>
    <p>This information allows us and other companies to, among other things, analyze and track usage, determine the
        popularity
        of certain content, and deliver advertisements that may be more targeted to your interests. Please note this
        Privacy
        Policy only covers the collection of information by our Service and does not cover the collection of information
        by any
        third party advertisers or analytics providers.</p>
    <ul>
        <li>
            We use Google Analytics to collect statistical information regarding how the website is used. This
            information is not personally identifiable.
        </li>
        <li>
            We use Google AdSense to display ads on some of our pages. Google Adsense may use user data.
            You can review Google's privacy policy regarding advertising <a
                href="https://policies.google.com/technologies/ads">here</a>.
        </li>
        <li>
            The <a href="https://support.google.com/adsense/answer/2839090">DoubleClick cookie</a> is used by Google in
            the ads served on the websites of its partners, such as websites
            displaying AdSense ads or participating in Google certified ad networks. When users visit a partner's
            website
            and either view or click on an ad, a cookie may be dropped on that end user's browser.
        </li>
    </ul>


    <h2>Links To Other Sites</h2>
    <p>Our Service may contain links to other sites that are not operated by us. If you click on a third party link, you
        will be directed to that third party's site. We strongly advise you to review the Privacy Policy of every site
        you
        visit.</p>
    <p>We have no control over and assume no responsibility for the content, privacy policies or practices of any third
        party sites or services.</p>


    <h2>Children's Privacy</h2>
    <p>Our Service does not address anyone under the age of 18 ("Children").</p>
    <p>We do not knowingly collect personally identifiable information from anyone under the age of 18. If you are a
        parent
        or guardian and you are aware that your Children has provided us with Personal Data, please contact us. If we
        become
        aware that we have collected Personal Data from children without verification of parental consent, we take steps
        to
        remove that information from our servers.</p>


    <h2>Changes To This Privacy Policy</h2>
    <p>We may update our Privacy Policy from time to time. We will notify you of any changes by posting the new Privacy
        Policy on this page.</p>
    <p>We will let you know via email and/or a prominent notice on our Service, prior to the change becoming effective
        and
        update the "effective date" at the top of this Privacy Policy.</p>
    <p>You are advised to review this Privacy Policy periodically for any changes. Changes to this Privacy Policy are
        effective when they are posted on this page.</p>


    <h2>Contact Us</h2>
    <p>If you have any questions about this Privacy Policy, please contact us:</p>
    <ul>
        <li>By email: privacy@keystone.guru</li>
    </ul>

    <span data-ccpa-link="1"></span>

@endsection
