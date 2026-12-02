<?php
/** Public pharmacy software introduction. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$sign_in = wp_login_url( network_home_url( '/app/' ) );
$home = network_home_url( '/' );
$whatsapp = 'https://wa.me/263772119106?text=' . rawurlencode( 'Hello, I am interested in PharmaSure for my pharmacy. Please share information about the software, pricing and how to get started.' );
$features = array(
 array( 'Inventory management', 'Track stock quantities, medicine batches, expiry dates and stock movements across your branches.' ),
 array( 'Prescription dispensing', 'Keep patient records, review prescriptions, record directions and print dispensing labels.' ),
 array( 'Point of sale', 'Process barcode sales, hold carts, accept split payments and manage separate cashier till sessions.' ),
 array( 'Claims management', 'Manage medical aid claims alongside your pharmacy operations.' ),
 array( 'Reports and reconciliation', 'Review sales, stock and cash activity to help you understand daily performance and reconcile tills.' ),
 array( 'Team and branch access', 'Give staff access based on their roles and manage operations across pharmacy branches.' ),
);
?>
<div class="pharma-landing">
<a class="pl-skip" href="#wp--skip-link--target">Skip to content</a>
<header class="pl-header"><div class="pl-wrap pl-nav">
<a class="pl-brand" href="<?php echo esc_url( $home ); ?>" aria-label="PharmaSure home"><span>Pharma<span class="pl-brand-accent">Sure</span><small>Pharmacy management software</small></span></a>
<nav aria-label="Main navigation"><a href="#platform">Features</a><a href="#workflow">Getting started</a><a href="#contact">Contact</a><a class="pl-button pl-button-small pl-button-outline" href="<?php echo esc_url( $sign_in ); ?>">Sign in</a></nav>
</div></header>
<main id="wp--skip-link--target">
<section class="pl-hero"><div class="pl-wrap pl-hero-grid">
<div><p class="pl-eyebrow">FOR PHARMACY OWNERS AND THEIR TEAMS</p>
<h1>Manage your pharmacy.<br>With a clearer view of every day.</h1>
<p class="pl-lead">PharmaSure is pharmacy management software for stock control, prescription dispensing, sales, claims and reporting. Bring your daily operations together in one workspace.</p>
<div class="pl-actions"><a class="pl-button" href="<?php echo esc_url( $whatsapp ); ?>">Enquire on WhatsApp <span aria-hidden="true">&rarr;</span></a><a class="pl-text-link" href="#platform">See what the software does &darr;</a></div>
<p class="pl-note">Interested in using PharmaSure? Talk to us about your pharmacy, pricing and setup.</p>
</div>
<aside class="pl-summary" aria-labelledby="pl-summary-title"><p class="pl-eyebrow">ONE CONNECTED WORKSPACE</p><h2 id="pl-summary-title">Know what is happening in your pharmacy.</h2><ul><li><strong>Your stock</strong><span>Quantities, batches and expiry dates.</span></li><li><strong>Your counter</strong><span>Prescriptions, dispensing and sales.</span></li><li><strong>Your business</strong><span>Claims, reports, staff and branches.</span></li></ul><a class="pl-text-link" href="#workflow">How to get started &rarr;</a></aside>
</div></section>
<section class="pl-section pl-wrap" id="platform"><div class="pl-section-heading"><p class="pl-eyebrow">WHAT PHARMASURE DOES</p><h2>Software for your daily pharmacy operations.</h2><p>Practical tools for the work your team handles every day, from receiving stock to reviewing sales.</p></div>
<div class="pl-features"><?php foreach ( $features as $feature ) : ?><article><h3><?php echo esc_html( $feature[0] ); ?></h3><p><?php echo esc_html( $feature[1] ); ?></p></article><?php endforeach; ?></div></section>
<section class="pl-workflow" id="workflow"><div class="pl-wrap"><div class="pl-section-heading"><p class="pl-eyebrow">GETTING STARTED</p><h2>Find out if PharmaSure fits your pharmacy.</h2><p>Start with an inquiry so you can understand the software and discuss the terms before getting started.</p></div><ol><li><span>01</span><h3>Tell us about your pharmacy</h3><p>Message us with your pharmacy name, number of branches and the tasks you want to manage.</p></li><li><span>02</span><h3>Discuss the software and pricing</h3><p>Ask about the features you need, available plans, costs and what is involved in setup.</p></li><li><span>03</span><h3>Arrange your access</h3><p>Discuss the next steps for your pharmacy and team. Existing users can sign in with the account provided by their administrator.</p></li></ol></div></section>
<section class="pl-wrap pl-contact" id="contact" aria-labelledby="pl-contact-title"><div><p class="pl-eyebrow">TALK TO US</p><h2 id="pl-contact-title">Interested in using PharmaSure?</h2><p>Contact us for software inquiries, pricing and guidance on getting your pharmacy started.</p><p class="pl-contact-number">WhatsApp: <a href="<?php echo esc_url( $whatsapp ); ?>">+263 772 119 106</a></p></div><div class="pl-contact-actions"><a class="pl-button" href="<?php echo esc_url( $whatsapp ); ?>">Chat with us on WhatsApp &rarr;</a><p>Opens WhatsApp with an inquiry ready for you to review and send.</p></div></section>
<section class="pl-existing"><div class="pl-wrap"><p><strong>Already using PharmaSure?</strong> Sign in to access your pharmacy workspace.</p><a class="pl-text-link" href="<?php echo esc_url( $sign_in ); ?>">Sign in &rarr;</a></div></section>
</main>
<footer class="pl-footer"><div class="pl-wrap"><a class="pl-brand" href="<?php echo esc_url( $home ); ?>"><span>Pharma<span class="pl-brand-accent">Sure</span></span></a><p>Designed and engineered by Infinity Lines of Code Pvt Ltd.</p><a href="#contact">Contact us</a></div></footer>
</div>
