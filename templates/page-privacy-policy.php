<?php
/**
 * Template Name: Privacy Policy
 * Template Post Type: page
 */
if (!defined('ABSPATH')) { exit; } // A direct request to this file stops here instead of logging a PHP fatal.

// Its styles (css/kop-styles.css) were never enqueued, so the page
// rendered unstyled, straight on the site's gradient.
$kop_styles_css = get_stylesheet_directory() . '/css/kop-styles.css';
if (file_exists($kop_styles_css)) {
    wp_enqueue_style('kop-styles', get_stylesheet_directory_uri() . '/css/kop-styles.css', array('kop-colors'), filemtime($kop_styles_css));
}

get_header();
?>

<div class="kop-privacy">
  <div class="kop-privacy__container">

    <h1>Privacy Policy</h1>
    <p class="kop-privacy__updated">Last updated: <?php echo date('F j, Y'); ?></p>

    <?php kop_ie_html_start('privacy:who-we-are', 'Privacy policy: Who We Are'); ?>
    <section>
      <h2>Who We Are</h2>
      <p>Kids Over Profits (<strong>kidsoverprofits.com</strong>) is a research project documenting the Troubled Teen Industry (TTI). We are not a commercial service and do not sell products or services.</p>
    </section>
    <?php kop_ie_html_end(); ?>

    <?php kop_ie_html_start('privacy:information-we-collect', 'Privacy policy: Information We Collect'); ?>
    <section>
      <h2>Information We Collect</h2>

      <h3>Public Data Submissions</h3>
      <p>When you submit facility information, a wiki entry, or a news tip through our public forms, we collect:</p>
      <ul>
        <li>The data you enter in the form (facility names, locations, organizations, personnel, etc.)</li>
        <li>An optional reason or notes you include with your submission</li>
        <li>Your IP address, automatically captured to help detect spam and abuse</li>
        <li>Optionally, an email address <em>only if you choose to provide one</em></li>
      </ul>
      <p>All public submissions are held in a pending queue and reviewed by an admin before any data is published.</p>

      <h3>Contact Form</h3>
      <p>When you write to us through the <a href="<?php echo esc_url(home_url('/contact/')); ?>">contact form</a>, we keep only what you type into it:</p>
      <ul>
        <li>What your message is about, and your message</li>
        <li>Your email address, so we can answer you</li>
        <li>Optionally, your name, a facility or program, and how you would like to be reached (email, Signal or phone, with the username or number you give)</li>
      </ul>
      <p>We do not store your IP address or browser with your message. To limit spam, we count how many messages a device sends in a day, using a scrambled code that cannot be turned back into your IP address and is erased after a day.</p>
      <p>Only the Kids Over Profits team reads contact messages. They are never published, and we never share your message, your name or your contact details with anyone without your consent. We do not send an automatic reply.</p>

      <h3>Automatically Collected Data</h3>
      <p>Like most websites, our server logs standard request data including IP addresses, browser type, and pages visited. These logs are used solely for security monitoring and are not shared.</p>

      <h3>Cookies</h3>
      <p>We use only the standard WordPress session cookies required for admin login. We do not use tracking cookies, advertising cookies, or analytics cookies.</p>
    </section>
    <?php kop_ie_html_end(); ?>

    <?php kop_ie_html_start('privacy:how-we-use-your-information', 'Privacy policy: How We Use Your Information'); ?>
    <section>
      <h2>How We Use Your Information</h2>
      <ul>
        <li><strong>IP addresses</strong> — to detect spam submissions and investigate abuse; not used to identify or track ordinary visitors</li>
        <li><strong>Submitted data</strong> — to review and, if accurate, incorporate into our public database of TTI facilities</li>
        <li><strong>Email addresses (optional)</strong> — to follow up on your submission if we have questions; never used for marketing</li>
        <li><strong>Contact messages</strong> — to read and answer what you wrote, the way you asked to be reached; never used for marketing or added to a mailing list</li>
      </ul>
    </section>
    <?php kop_ie_html_end(); ?>

    <?php kop_ie_html_start('privacy:third-party-services', 'Privacy policy: Third-Party Services'); ?>
    <section>
      <h2>Third-Party Services</h2>
      <p>We use the following external services. No personally identifying information about site visitors is shared with these services.</p>
      <ul>
        <li><strong>Cloudmersive</strong> — URLs and files included in submissions are scanned for malware before being stored. Cloudmersive receives only the URL or file content, not your identity or IP address.</li>
        <li><strong>Congress.gov API</strong> — used to retrieve public legislative data. No visitor data is transmitted.</li>
      </ul>
      <p>We do not use Google Analytics, Facebook Pixel, or any other behavioral tracking or advertising service.</p>
    </section>
    <?php kop_ie_html_end(); ?>

    <?php kop_ie_html_start('privacy:data-retention', 'Privacy policy: Data Retention'); ?>
    <section>
      <h2>Data Retention</h2>
      <p>Submitted data is retained indefinitely for research purposes. If you submitted information and wish to request its removal, contact us at the address below.</p>
      <p>Contact messages are kept so we can follow up on them. If you ask, we will erase your message and your contact details for good.</p>
    </section>
    <?php kop_ie_html_end(); ?>

    <?php kop_ie_html_start('privacy:your-rights', 'Privacy policy: Your Rights'); ?>
    <section>
      <h2>Your Rights</h2>
      <p>You may request to:</p>
      <ul>
        <li>Access the data we hold about a submission you made</li>
        <li>Correct inaccurate data</li>
        <li>Delete your submission from our pending queue (before it is approved)</li>
      </ul>
      <p>We will respond to verified requests within 30 days.</p>
    </section>
    <?php kop_ie_html_end(); ?>

    <?php kop_ie_html_start('privacy:children-s-privacy', 'Privacy policy: Children\'s Privacy'); ?>
    <section>
      <h2>Children's Privacy</h2>
      <p>This site is a research resource and is not directed at children under 13. We do not knowingly collect personal information from children.</p>
    </section>
    <?php kop_ie_html_end(); ?>

    <section>
      <h2>Contact</h2>
      <p>Questions or requests regarding this policy can be sent to: <a href="mailto:<?php echo antispambot(get_option('admin_email')); ?>"><?php echo antispambot(get_option('admin_email')); ?></a></p>
    </section>

  </div>
</div>

<?php get_footer(); ?>
