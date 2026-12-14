<?php
/**
 * Plugin Name:       Library Hours
 * Description:        No-code library hours: staff edit hours under Library Hours in wp-admin and click Save. Show them anywhere with the [library_hours] shortcode. Replaces LibCal hours.
 * Version:           1.3.1
 * Author:            Thomas Scharff
 * License:           GPL-2.0+
 * Requires at least: 5.6
 * Requires PHP:      7.2
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'LIBHOURS_OPTION', 'libhours_data' );

/* ------------------------------------------------------------------ *
 *  Data
 * ------------------------------------------------------------------ */

function libhours_default() {
	return array(
		'libraryName' => get_bloginfo( 'name' ),
		'timezone'    => 'America/New_York',
		'weekly'      => array(
			'0' => array( array( 'open' => '12:00', 'close' => '24:00' ) ),
			'1' => array( array( 'open' => '08:00', 'close' => '24:00' ) ),
			'2' => array( array( 'open' => '08:00', 'close' => '24:00' ) ),
			'3' => array( array( 'open' => '08:00', 'close' => '24:00' ) ),
			'4' => array( array( 'open' => '08:00', 'close' => '24:00' ) ),
			'5' => array( array( 'open' => '08:00', 'close' => '18:00' ) ),
			'6' => array( array( 'open' => '10:00', 'close' => '18:00' ) ),
		),
		'exceptions'  => array(),
	);
}

function libhours_get() {
	$v = get_option( LIBHOURS_OPTION );
	if ( empty( $v ) || ! is_array( $v ) ) { $v = libhours_default(); }
	if ( ! isset( $v['weekly'] ) )     { $v['weekly'] = array(); }
	if ( ! isset( $v['exceptions'] ) ) { $v['exceptions'] = array(); }
	if ( ! isset( $v['ranges'] ) )     { $v['ranges'] = array(); }
	return $v;
}

/** Validate "HH:MM" (00:00–24:00). */
function libhours_valid_time( $t ) {
	return is_string( $t ) && preg_match( '/\A(?:(?:[01][0-9]|2[0-3]):[0-5][0-9]|24:00)\z/', $t );
}

/** Validate "YYYY-MM-DD" as a real calendar date. */
function libhours_valid_date( $d ) {
	return is_string( $d ) && preg_match( '/\A(\d{4})-(\d{2})-(\d{2})\z/', $d, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
}

/** Sanitize a weekly map {"0".."6":[{open,close}]}. */
function libhours_sanitize_weekly( $weekly ) {
	$out    = array();
	$weekly = is_array( $weekly ) ? $weekly : array();
	for ( $d = 0; $d < 7; $d++ ) {
		$key    = (string) $d;
		$blocks = isset( $weekly[ $key ] ) && is_array( $weekly[ $key ] ) ? $weekly[ $key ] : array();
		$clean  = array();
		foreach ( $blocks as $b ) {
			if ( is_array( $b ) && isset( $b['open'], $b['close'] )
				&& libhours_valid_time( $b['open'] ) && libhours_valid_time( $b['close'] ) ) {
				$clean[] = array( 'open' => $b['open'], 'close' => $b['close'] );
			}
		}
		$out[ $key ] = $clean;
	}
	return $out;
}

/** Sanitize an exceptions map {"YYYY-MM-DD": {closed,note} | [{open,close}]}. */
function libhours_sanitize_exceptions( $exc ) {
	$out = array();
	$exc = is_array( $exc ) ? $exc : array();
	foreach ( $exc as $date => $val ) {
		if ( ! libhours_valid_date( (string) $date ) ) { continue; }
		if ( isset( $val['closed'] ) && $val['closed'] ) {
			$entry = array( 'closed' => true );
			if ( ! empty( $val['note'] ) ) { $entry['note'] = sanitize_text_field( $val['note'] ); }
			$out[ $date ] = $entry;
		} elseif ( is_array( $val ) && isset( $val[0]['open'], $val[0]['close'] )
			&& libhours_valid_time( $val[0]['open'] ) && libhours_valid_time( $val[0]['close'] ) ) {
			$out[ $date ] = array( array( 'open' => $val[0]['open'], 'close' => $val[0]['close'] ) );
		}
	}
	return $out;
}

/** Sanitize term ranges: [{start,end,label,weekly}]; drop rows with bad/reversed dates. */
function libhours_sanitize_ranges( $ranges ) {
	$out    = array();
	$ranges = is_array( $ranges ) ? $ranges : array();
	foreach ( $ranges as $r ) {
		if ( ! is_array( $r ) ) { continue; }
		$start = isset( $r['start'] ) ? (string) $r['start'] : '';
		$end   = isset( $r['end'] ) ? (string) $r['end'] : '';
		if ( ! libhours_valid_date( $start ) || ! libhours_valid_date( $end ) || $end < $start ) { continue; }
		$out[] = array(
			'start'  => $start,
			'end'    => $end,
			'label'  => isset( $r['label'] ) ? sanitize_text_field( $r['label'] ) : '',
			'weekly' => libhours_sanitize_weekly( isset( $r['weekly'] ) ? $r['weekly'] : array() ),
		);
	}
	return $out;
}

/** Sanitize one schedule object {weekly, exceptions, ranges}. */
function libhours_sanitize_schedule( $s ) {
	$s = is_array( $s ) ? $s : array();
	return array(
		'weekly'     => libhours_sanitize_weekly( isset( $s['weekly'] ) ? $s['weekly'] : array() ),
		'exceptions' => libhours_sanitize_exceptions( isset( $s['exceptions'] ) ? $s['exceptions'] : array() ),
		'ranges'     => libhours_sanitize_ranges( isset( $s['ranges'] ) ? $s['ranges'] : array() ),
	);
}

/** Whitelist + validate incoming data so only clean hours are stored. */
function libhours_sanitize( $in ) {
	$out = array(
		'libraryName' => 'Library',
		'timezone'    => 'America/New_York',
		'weekly'      => array(),
		'exceptions'  => array(),
		'ranges'      => array(),
	);
	if ( isset( $in['libraryName'] ) ) {
		$out['libraryName'] = sanitize_text_field( $in['libraryName'] );
	}
	if ( isset( $in['timezone'] ) && in_array( $in['timezone'], timezone_identifiers_list(), true ) ) {
		$out['timezone'] = $in['timezone'];
	}

	$reg = libhours_sanitize_schedule( array(
		'weekly'     => isset( $in['weekly'] ) ? $in['weekly'] : array(),
		'exceptions' => isset( $in['exceptions'] ) ? $in['exceptions'] : array(),
		'ranges'     => isset( $in['ranges'] ) ? $in['ranges'] : array(),
	) );
	$out['weekly']     = $reg['weekly'];
	$out['exceptions'] = $reg['exceptions'];
	$out['ranges']     = $reg['ranges'];

	// Guest schedule is optional; only stored when present (staff added it).
	if ( isset( $in['guest'] ) && is_array( $in['guest'] ) ) {
		$out['guest'] = libhours_sanitize_schedule( $in['guest'] );
	}
	return $out;
}

/** The regular (building) schedule = top-level weekly/exceptions/ranges. */
function libhours_regular( $opt ) {
	return array(
		'weekly'     => isset( $opt['weekly'] ) ? $opt['weekly'] : array(),
		'exceptions' => isset( $opt['exceptions'] ) ? $opt['exceptions'] : array(),
		'ranges'     => isset( $opt['ranges'] ) ? $opt['ranges'] : array(),
	);
}
/** The guest schedule, or null when not configured. */
function libhours_guest( $opt ) {
	return ( isset( $opt['guest'] ) && is_array( $opt['guest'] ) ) ? $opt['guest'] : null;
}

/**
 * Resolve a schedule for a date. Precedence: exception > last matching range (most
 * recently added wins when ranges overlap) > weekly.
 * Returns ['blocks'=>[{open,close}...], 'note'=>string, 'closed'=>bool].
 */
function libhours_resolve( $schedule, $date ) {
	$exc = isset( $schedule['exceptions'] ) && is_array( $schedule['exceptions'] ) ? $schedule['exceptions'] : array();
	if ( isset( $exc[ $date ] ) ) {
		$e = $exc[ $date ];
		if ( isset( $e['closed'] ) && $e['closed'] ) {
			return array( 'blocks' => array(), 'note' => isset( $e['note'] ) ? $e['note'] : '', 'closed' => true );
		}
		if ( is_array( $e ) && isset( $e[0]['open'], $e[0]['close'] ) ) {
			return array( 'blocks' => array( array( 'open' => $e[0]['open'], 'close' => $e[0]['close'] ) ), 'note' => '', 'closed' => false );
		}
	}
	$ranges = isset( $schedule['ranges'] ) && is_array( $schedule['ranges'] ) ? $schedule['ranges'] : array();
	$dow    = (int) gmdate( 'w', strtotime( $date . ' 00:00:00' ) );
	$match  = null;
	foreach ( $ranges as $r ) {
		if ( isset( $r['start'], $r['end'] ) && $date >= $r['start'] && $date <= $r['end'] ) {
			$match = $r; // Keep scanning; a later (more recently added) range overrides an earlier overlapping one.
		}
	}
	if ( null !== $match ) {
		$mw = isset( $match['weekly'] ) && is_array( $match['weekly'] ) ? $match['weekly'] : array();
		$wk = isset( $mw[ (string) $dow ] ) && is_array( $mw[ (string) $dow ] ) ? $mw[ (string) $dow ] : array();
		return array( 'blocks' => $wk, 'note' => '', 'closed' => empty( $wk ) );
	}
	$sw     = isset( $schedule['weekly'] ) && is_array( $schedule['weekly'] ) ? $schedule['weekly'] : array();
	$weekly = isset( $sw[ (string) $dow ] ) && is_array( $sw[ (string) $dow ] ) ? $sw[ (string) $dow ] : array();
	return array( 'blocks' => $weekly, 'note' => '', 'closed' => empty( $weekly ) );
}

/* ------------------------------------------------------------------ *
 *  REST API   (GET = public read for the widget, POST = save)
 * ------------------------------------------------------------------ */

add_action( 'rest_api_init', function () {
	register_rest_route( 'library-hours/v1', '/hours', libhours_rest_endpoints() );
} );

/** The GET and POST handlers for /hours. */
function libhours_rest_endpoints() {
	return array(
		array(
			'methods'             => 'GET',
			'callback'            => function () {
				return rest_ensure_response( libhours_get() );
			},
			'permission_callback' => '__return_true',
		),
		array(
			'methods'             => 'POST',
			'callback'            => function ( WP_REST_Request $req ) {
				$body = $req->get_json_params();
				if ( ! is_array( $body ) || ! isset( $body['weekly'] ) ) {
					return new WP_Error( 'libhours_bad_data', 'Invalid hours data.', array( 'status' => 400 ) );
				}
				update_option( LIBHOURS_OPTION, libhours_sanitize( $body ) );
				return rest_ensure_response( array( 'ok' => true ) );
			},
			'permission_callback' => function () {
				return current_user_can( 'edit_pages' );
			},
		),
	);
}

/* ------------------------------------------------------------------ *
 *  Admin editor page
 * ------------------------------------------------------------------ */

add_action( 'admin_menu', function () {
	// An earlier copy loaded in this same request adds its own menu; one is enough.
	if ( libhours_old_copy_loaded() ) { return; }
	add_menu_page(
		'Library Hours',
		'Library Hours',
		'edit_pages',
		'library-hours',
		'libhours_admin_page',
		'dashicons-clock',
		30
	);
} );

function libhours_admin_page() {
	$root  = esc_url_raw( rest_url( 'library-hours/v1/hours' ) );
	$nonce = wp_create_nonce( 'wp_rest' );

	echo '<div class="wrap"><h1>Library Hours</h1>';
	echo '<p style="max-width:680px;color:#555">Set your hours below and click <strong>Save &amp; publish</strong>. Changes go live on the website immediately — no files, no code. Add the hours to any page or widget with the shortcode <code>[library_hours]</code>.</p>';

	// Config for the editor JS (safely JSON-encoded, no interpolation issues).
	echo '<script>window.LIBHOURS_ADMIN=' . wp_json_encode( array( 'root' => $root, 'nonce' => $nonce ) ) . ';</script>';

	echo libhours_editor_markup(); // phpcs:ignore WordPress.Security.EscapeOutput
	echo '</div>';
}

/** The editor UI + JS. Nowdoc => no PHP interpolation of $ in JS. */
function libhours_editor_markup() {
	return <<<'HTML'
<style>
  #libhours-ed{--accent:#00539b;--line:#dcdcdc;--muted:#666;--ok:#1a7f37;max-width:820px;font-size:14px}
  #libhours-ed .card{background:#fff;border:1px solid var(--line);border-radius:10px;padding:16px 18px;margin:16px 0}
  #libhours-ed h2{font-size:1.05rem;margin:0 0 12px}
  #libhours-ed .step{display:inline-block;background:var(--accent);color:#fff;border-radius:999px;width:22px;height:22px;text-align:center;line-height:22px;font-size:.8rem;margin-right:8px}
  #libhours-ed select,#libhours-ed input[type=text],#libhours-ed input[type=date]{font:inherit;padding:6px 8px;border:1px solid var(--line);border-radius:6px;background:#fff}
  #libhours-ed .day{display:flex;align-items:center;gap:10px;padding:9px 0;border-top:1px solid #eee;flex-wrap:wrap}
  #libhours-ed .day:first-of-type{border-top:none}
  #libhours-ed .day__name{width:96px;font-weight:600}
  #libhours-ed .toggle{display:flex;align-items:center;gap:6px;font-weight:600;font-size:.85rem;color:var(--muted)}
  #libhours-ed .blocks{display:flex;flex-direction:column;gap:6px;flex:1;min-width:220px}
  #libhours-ed .block{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
  #libhours-ed .to{color:var(--muted)}
  #libhours-ed .b{cursor:pointer;border:1px solid var(--accent);background:var(--accent);color:#fff;padding:8px 14px;border-radius:7px;font-weight:600;font-size:.9rem}
  #libhours-ed .b.sec{background:#fff;color:var(--accent)}
  #libhours-ed .b.ghost{background:#fff;color:var(--muted);border-color:var(--line)}
  #libhours-ed .b.tiny{padding:3px 9px;font-size:.8rem;border-radius:5px}
  #libhours-ed .exc{display:flex;align-items:flex-end;gap:8px;padding:8px 0;border-top:1px solid #eee;flex-wrap:wrap}
  #libhours-ed .exc:first-of-type{border-top:none}
  #libhours-ed .exc label{font-size:.82rem;color:var(--muted)}
  #libhours-ed .excn{flex-basis:100%;font-size:.82rem;color:var(--muted)}
  #libhours-ed .excn.bad{color:#b42318;font-weight:600}
  #libhours-ed .hint{font-size:.82rem;color:var(--muted);margin:6px 0 0}
  #libhours-ed .bar{display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin-top:8px}
  #libhours-ed .status{font-weight:600}
  #libhours-ed .b.sched{background:#fff;color:var(--accent)}
  #libhours-ed .b.sched.on{background:var(--accent);color:#fff}
  #libhours-ed .calnote{font-size:.72rem;font-weight:600;color:var(--accent);background:#eef4fb;border-radius:999px;padding:2px 10px;margin-left:6px;vertical-align:middle}
  #libhours-ed .rrow{display:flex;align-items:center;gap:10px;padding:7px 0;border-top:1px solid #eee}
  #libhours-ed .rrow:first-of-type{border-top:none}
  #libhours-ed .radd{display:flex;gap:12px;align-items:end;flex-wrap:wrap;margin-top:10px}
  #libhours-ed .radd label{font-size:.82rem;color:var(--muted)}
</style>

<div id="libhours-ed">
  <div class="card">
    <h2><span class="step">1</span>Choose a calendar to edit</h2>
    <div id="libhours-cal-target" class="bar"></div>
    <p class="hint"><strong>Library Hours</strong> is the main building schedule — it feeds the homepage widget and room booking. <strong>Guest Hours</strong> is a separate schedule patrons can switch to on the hours page; use it if guests have different hours. A brand-new Guest schedule starts as a copy of your Library weekly hours, so you can just adjust it below. Everything below — weekly hours, date ranges, holidays — applies to whichever calendar is selected here.</p>
  </div>

  <div class="card">
    <h2><span class="step">2</span>Set hours <span id="libhours-week-cal" class="calnote"></span></h2>
    <div id="libhours-week"></div>
    <p class="hint">These are the everyday hours for the selected calendar. Uncheck <em>Open</em> to mark a day closed. Use <em>+ add hours</em> for a split day. Choose <em>Midnight (end of day)</em> for late-night or 24-hour service.</p>
  </div>

  <div class="card">
    <h2><span class="step">3</span>Apply these hours to a date range</h2>
    <div id="libhours-ranges"></div>
    <div class="radd">
      <label>Start date<br><input id="libhours-r-start" type="date"></label>
      <label>End date<br><input id="libhours-r-end" type="date"></label>
    </div>
    <p class="hint">Use this to set term or seasonal hours in advance (e.g. Fall Semester). Set the hours in <em>Set hours</em> above, enter a start and end date here, then click <strong>Save &amp; publish</strong>. Those hours apply to that span only — <strong>your everyday hours stay unchanged</strong>. Leave the dates empty to have Save &amp; publish update the everyday hours instead. Ranges override the everyday hours; holidays below still override ranges.</p>
  </div>

  <div class="card">
    <h2><span class="step">4</span>Holidays &amp; special dates</h2>
    <div id="libhours-exc"></div>
    <div class="bar"><button type="button" class="b sec" id="libhours-addexc">+ Add a holiday or special date</button></div>
    <p class="hint">These override the weekly schedule (and any date range) for the dates you choose. For one day, enter just the <em>From</em> date. For several days in a row (e.g. a winter break), also enter the last day in <em>To</em>. Add a note (e.g. "Thanksgiving") to tell visitors why.</p>
  </div>

  <div class="bar">
    <button type="button" class="b" id="libhours-save">Save &amp; publish</button>
    <button type="button" class="b ghost" id="libhours-reset">Reset hours to standard</button>
    <span class="status" id="libhours-status" role="status" aria-live="polite"></span>
  </div>
</div>

<script>
(function(){
"use strict";
HTML
	. "\n" . libhours_exc_js() . "\n" . <<<'HTML'
var DAYS=["Sunday","Monday","Tuesday","Wednesday","Thursday","Friday","Saturday"];
function opts(){var a=[];for(var m=0;m<1440;m+=30){var h=Math.floor(m/60),mm=m%60,ap=h<12?"AM":"PM",hh=h%12;if(hh===0)hh=12;var v=(h<10?"0"+h:h)+":"+(mm<10?"0"+mm:mm);var l=hh+":"+(mm<10?"0"+mm:mm)+" "+ap;if(m===0)l="12:00 AM (midnight)";if(m===720)l="12:00 PM (noon)";a.push({v:v,l:l});}a.push({v:"24:00",l:"Midnight (end of day)"});return a;}
var T=opts();
function tsel(sel){var s=document.createElement("select");T.forEach(function(o){var e=document.createElement("option");e.value=o.v;e.textContent=o.l;if(o.v===sel)e.selected=true;s.appendChild(e);});return s;}
function clone(o){return JSON.parse(JSON.stringify(o));}
var STD={"0":[{open:"12:00",close:"24:00"}],"1":[{open:"08:00",close:"24:00"}],"2":[{open:"08:00",close:"24:00"}],"3":[{open:"08:00",close:"24:00"}],"4":[{open:"08:00",close:"24:00"}],"5":[{open:"08:00",close:"18:00"}],"6":[{open:"10:00",close:"18:00"}]};
var meta={libraryName:"Library",timezone:"America/New_York"};
var sched={library:{weekly:clone(STD),ranges:[],exceptions:[]},guest:null};
var target="library";
var work=clone(STD);        // the "Set hours" grid (block 2), separate from each schedule's stored everyday weekly
var guestCommitted=false;   // only save guest once the user actually sets it

function buildWeek(weekly,host){
  host.innerHTML="";
  for(var d=0;d<7;d++){(function(d){
    var blocks=weekly[String(d)]||[];var open=blocks.length>0;
    var row=document.createElement("div");row.className="day";
    var nm=document.createElement("div");nm.className="day__name";nm.textContent=DAYS[d];row.appendChild(nm);
    var tg=document.createElement("label");tg.className="toggle";
    var cb=document.createElement("input");cb.type="checkbox";cb.checked=open;
    cb.onchange=function(){weekly[String(d)]=cb.checked?[{open:"08:00",close:"17:00"}]:[];buildWeek(weekly,host);};
    tg.appendChild(cb);tg.appendChild(document.createTextNode("Open"));row.appendChild(tg);
    var bw=document.createElement("div");bw.className="blocks";
    if(!open){var c=document.createElement("span");c.className="to";c.textContent="Closed";bw.appendChild(c);}
    else{blocks.forEach(function(b,i){
      var bl=document.createElement("div");bl.className="block";
      var os=tsel(b.open);os.onchange=function(){b.open=os.value;};
      var to=document.createElement("span");to.className="to";to.textContent="to";
      var cs=tsel(b.close);cs.onchange=function(){b.close=cs.value;};
      bl.appendChild(os);bl.appendChild(to);bl.appendChild(cs);
      if(blocks.length>1){var rm=document.createElement("button");rm.type="button";rm.className="b ghost tiny";rm.textContent="remove";rm.onclick=function(){blocks.splice(i,1);buildWeek(weekly,host);};bl.appendChild(rm);}
      bw.appendChild(bl);
    });
    var add=document.createElement("button");add.type="button";add.className="b ghost tiny";add.textContent="+ add hours";add.onclick=function(){blocks.push({open:"13:00",close:"17:00"});buildWeek(weekly,host);};bw.appendChild(add);}
    row.appendChild(bw);host.appendChild(row);
  })(d);}
}
function fmtDate(s){if(!s)return s;var p=s.split("-");if(p.length!==3)return s;var M=["Jan","Feb","Mar","Apr","May","Jun","Jul","Aug","Sep","Oct","Nov","Dec"];return M[parseInt(p[1],10)-1]+" "+parseInt(p[2],10)+", "+p[0];}
function cur(){return target==="guest"?sched.guest:sched.library;}
function switchTarget(t){
  if(t==="guest"&&!sched.guest){sched.guest={weekly:clone(sched.library.weekly),ranges:[],exceptions:[]};}
  target=t;work=clone(cur().weekly);
  var si=document.getElementById("libhours-r-start"),ei=document.getElementById("libhours-r-end");if(si)si.value="";if(ei)ei.value="";
  renderAll();
}
function renderTabs(){
  var host=document.getElementById("libhours-cal-target");host.innerHTML="";
  [["library","Library Hours"],["guest","Guest Hours"]].forEach(function(o){
    var b=document.createElement("button");b.type="button";b.className="b sched"+(target===o[0]?" on":"");b.textContent=o[1];
    b.onclick=function(){switchTarget(o[0]);};
    host.appendChild(b);
  });
}
function renderWeek(){document.getElementById("libhours-week-cal").textContent=target==="guest"?"Guest Hours":"Library Hours";buildWeek(work,document.getElementById("libhours-week"));}
function renderRanges(){
  var w=document.getElementById("libhours-ranges");w.innerHTML="";var ranges=cur().ranges;
  if(ranges.length===0){var p=document.createElement("p");p.className="hint";p.textContent="No date ranges yet — the hours above apply to every date on this calendar.";w.appendChild(p);return;}
  ranges.forEach(function(r,i){
    var row=document.createElement("div");row.className="rrow";
    var span=document.createElement("span");span.textContent=fmtDate(r.start)+" – "+fmtDate(r.end);row.appendChild(span);
    var rm=document.createElement("button");rm.type="button";rm.className="b ghost tiny";rm.textContent="remove";rm.onclick=function(){cur().ranges.splice(i,1);renderRanges();flash("Range removed — click Save & publish to make it live.");};row.appendChild(rm);
    w.appendChild(row);
  });
}
function renderExc(){
  var w=document.getElementById("libhours-exc");w.innerHTML="";var exc=cur().exceptions;
  if(exc.length===0){var p=document.createElement("p");p.className="hint";p.textContent="No special dates yet.";w.appendChild(p);}
  exc.forEach(function(ex,i){
    var row=document.createElement("div");row.className="exc";
    var nid="libhours-exc-n-"+i,cnt=document.createElement("span");cnt.id=nid;
    function upd(){var c=excCheck(ex);cnt.className="excn"+(c.bad?" bad":"");cnt.textContent=c.text;}
    function dateIn(lab,val){var l=document.createElement("label");l.appendChild(document.createTextNode(lab));l.appendChild(document.createElement("br"));var d=document.createElement("input");d.type="date";d.value=val||"";d.setAttribute("aria-describedby",nid);l.appendChild(d);row.appendChild(l);return d;}
    var dt=dateIn("From",ex.date),de=dateIn("To (optional)",ex.end);de.min=ex.date||"";
    dt.onchange=function(){ex.date=dt.value;de.min=dt.value;upd();};
    de.onchange=function(){ex.end=de.value;upd();};
    var kd=document.createElement("select");[["closed","Closed"],["hours","Special hours"]].forEach(function(o){var e=document.createElement("option");e.value=o[0];e.textContent=o[1];if(ex.kind===o[0])e.selected=true;kd.appendChild(e);});
    kd.onchange=function(){ex.kind=kd.value;if(ex.kind==="hours"&&!ex.open){ex.open="09:00";ex.close="17:00";}renderExc();};row.appendChild(kd);
    if(ex.kind==="hours"){var os=tsel(ex.open||"09:00");os.onchange=function(){ex.open=os.value;};var to=document.createElement("span");to.className="to";to.textContent="to";var cs=tsel(ex.close||"17:00");cs.onchange=function(){ex.close=cs.value;};row.appendChild(os);row.appendChild(to);row.appendChild(cs);}
    var nt=document.createElement("input");nt.type="text";nt.placeholder="Note (e.g. Thanksgiving)";nt.value=ex.note||"";nt.size=16;nt.oninput=function(){ex.note=nt.value;};row.appendChild(nt);
    var rm=document.createElement("button");rm.type="button";rm.className="b ghost tiny";rm.textContent="remove";rm.onclick=function(){cur().exceptions.splice(i,1);renderExc();};row.appendChild(rm);
    upd();row.appendChild(cnt);
    w.appendChild(row);
  });
}
function renderAll(){renderTabs();renderWeek();renderRanges();renderExc();}
// Each editor row covers From..To (To empty = one day); it is stored as one exception per date.
function excVal(ex){if(ex.kind==="closed"){var v={closed:true};if(ex.note)v.note=ex.note;return v;}return [{open:ex.open||"09:00",close:ex.close||"17:00"}];}
function excEntries(arr){var e=[];arr.forEach(function(ex){if(ex.date)e.push({from:ex.date,to:ex.end||"",value:excVal(ex)});});return e;}
function excMap(arr){return libhoursExcExpand(excEntries(arr)).map;}
function excCheck(ex){
  if(!ex.date&&!ex.end)return {text:"",bad:false};
  if(!ex.date)return {text:"Enter a From date, or clear To.",bad:true};
  var r=libhoursDateList(ex.date,ex.end);
  if(r.error==="order")return {text:"The To date is before the From date.",bad:true};
  if(r.error==="long")return {text:"That is "+r.days+" days. The most you can set at once is 366 days.",bad:true};
  if(r.error)return {text:"Enter a valid date.",bad:true};
  if(r.days===1)return {text:"1 day",bad:false};
  return {text:fmtDate(r.dates[0])+" to "+fmtDate(r.dates[r.days-1])+" · "+r.days+" days",bad:false};
}
// Before saving: refuse rows with bad dates, ask before one row replaces dates another row sets,
// then show the list as it will be stored (sorted, consecutive identical dates as one row).
function checkExc(){
  var cals=[["Library Hours",sched.library]];if(sched.guest&&(guestCommitted||target==="guest"))cals.push(["Guest Hours",sched.guest]);
  var replaced=0;
  for(var c=0;c<cals.length;c++){var s=cals[c][1];
    for(var i=0;i<s.exceptions.length;i++){var ex=s.exceptions[i],k=excCheck(ex);
      if(k.bad){flash("Not saved. Holidays & special dates"+(cals.length>1?" ("+cals[c][0]+")":"")+(ex.date?", "+fmtDate(ex.date):"")+": "+k.text,true);return false;}
    }
    replaced+=libhoursExcExpand(excEntries(s.exceptions)).replaced;
  }
  if(replaced>0&&!confirm((replaced===1?"1 date is":replaced+" dates are")+" already set by another holiday or special date. For "+(replaced===1?"that date":"those dates")+", the entry lower in the list will replace the one above it. Save and replace?")){flash("Not saved. Change the dates that overlap, or save again and choose OK to replace them.",true);return false;}
  cals.forEach(function(o){o[1].exceptions=parseExc(excMap(o[1].exceptions));});
  renderExc();
  return true;
}
function schedOut(s){var o={weekly:{},exceptions:excMap(s.exceptions),ranges:[]};for(var d=0;d<7;d++)o.weekly[String(d)]=clone(s.weekly[String(d)]||[]);s.ranges.forEach(function(r){if(!r.start||!r.end)return;var w={};for(var d=0;d<7;d++)w[String(d)]=clone(r.weekly[String(d)]||[]);o.ranges.push({start:r.start,end:r.end,label:r.label||"",weekly:w});});return o;}
function hasContent(s){for(var d=0;d<7;d++)if((s.weekly[String(d)]||[]).length)return true;return s.ranges.length>0||s.exceptions.length>0;}
function build(){var lib=schedOut(sched.library);var out={libraryName:meta.libraryName,timezone:meta.timezone,weekly:lib.weekly,exceptions:lib.exceptions,ranges:lib.ranges};if(sched.guest&&guestCommitted&&hasContent(sched.guest))out.guest=schedOut(sched.guest);return out;}
function doSave(msg){flash("Saving…");fetch(LIBHOURS_ADMIN.root,{method:"POST",headers:{"Content-Type":"application/json","X-WP-Nonce":LIBHOURS_ADMIN.nonce},body:JSON.stringify(build())}).then(function(r){if(!r.ok)throw new Error(r.status);return r.json();}).then(function(){flash(msg||"Saved — it's live on the website. ✓");}).catch(function(){flash("Save failed — please try again or reload the page.",true);});}
function parseExc(map){var arr=[];libhoursExcRuns(map).forEach(function(r){var v=r.value,e=r.end===r.start?"":r.end;if(v.closed){arr.push({date:r.start,end:e,kind:"closed",note:v.note||""});}else{arr.push({date:r.start,end:e,kind:"hours",open:v[0].open,close:v[0].close,note:""});}});return arr;}
function loadSched(c){var s={weekly:{},ranges:[],exceptions:parseExc(c&&c.exceptions)};for(var d=0;d<7;d++)s.weekly[String(d)]=clone((c&&c.weekly&&c.weekly[String(d)])||[]);if(c&&c.ranges&&c.ranges.length)c.ranges.forEach(function(r){var w={};for(var d=0;d<7;d++)w[String(d)]=clone((r.weekly&&r.weekly[String(d)])||[]);s.ranges.push({start:r.start||"",end:r.end||"",label:r.label||"",weekly:w});});return s;}
function loadCfg(cfg){meta.libraryName=cfg.libraryName||meta.libraryName;meta.timezone=cfg.timezone||meta.timezone;sched.library=loadSched(cfg);sched.guest=(cfg.guest&&typeof cfg.guest==="object")?loadSched(cfg.guest):null;guestCommitted=!!sched.guest;target="library";work=clone(cur().weekly);renderAll();}
function flash(msg,bad){var s=document.getElementById("libhours-status");s.textContent=msg;s.style.color=bad?"#b42318":"#1a7f37";}

document.getElementById("libhours-addexc").onclick=function(){cur().exceptions.push({date:"",end:"",kind:"closed",note:""});renderExc();};
document.getElementById("libhours-reset").onclick=function(){if(confirm("Reset the hours above to the standard schedule?")){work=clone(STD);renderWeek();}};
document.getElementById("libhours-save").onclick=function(){
  var si=document.getElementById("libhours-r-start"),ei=document.getElementById("libhours-r-end"),s=si.value,e=ei.value;
  if(!checkExc())return;
  if(s||e){
    if(!s||!e){flash("Enter both a start and end date for the range (or clear both).",true);return;}
    if(e<s){flash("The end date must be on or after the start date.",true);return;}
    cur().ranges.push({start:s,end:e,label:"",weekly:clone(work)});
    si.value="";ei.value="";renderRanges();
    // Deliberately leave `work` as-is (don't reset it to the everyday hours): the hours just
    // used for this range stay visible in "Set hours" so a second range added right after
    // reuses them instead of silently saving as closed every day.
    if(target==="guest")guestCommitted=true;
    doSave("Saved — those hours now apply "+fmtDate(s)+" – "+fmtDate(e)+". Your everyday hours are unchanged. ✓");
  }else{
    cur().weekly=clone(work);
    if(target==="guest")guestCommitted=true;
    doSave("Saved — it's live on the website. ✓");
  }
};

// Load current live hours on open.
fetch(LIBHOURS_ADMIN.root).then(function(r){return r.json();}).then(loadCfg).catch(function(){renderAll();});
})();
</script>
HTML;
}

/* ------------------------------------------------------------------ *
 *  Front-end widget  [library_hours]
 * ------------------------------------------------------------------ */

/** Shared JS: libhoursResolve(sch, dateKey, dow) -> {blocks, note}. Precedence: exception > last matching range (most recently added wins when ranges overlap) > weekly. */
function libhours_resolve_js() {
	return <<<'JS'
function libhoursResolve(sch, dateKey, dow){
  var exc = sch.exceptions && sch.exceptions[dateKey];
  if(exc){
    if(exc.closed) return {blocks:[], note:exc.note||""};
    if(Array.isArray(exc)) return {blocks:exc, note:""};
    if(exc.blocks) return {blocks:exc.blocks, note:exc.note||""};
  }
  var ranges = sch.ranges || [];
  var match = null;
  for(var i=0;i<ranges.length;i++){
    var r=ranges[i];
    if(r.start && r.end && dateKey>=r.start && dateKey<=r.end){
      match = r; // keep scanning; a later (more recently added) range overrides an earlier overlapping one
    }
  }
  if(match) return {blocks:libhoursDay(match.weekly,dow), note:""};
  return {blocks:libhoursDay(sch.weekly,dow), note:""};
}
function libhoursDay(weekly, dow){
  var d = weekly && typeof weekly==="object" ? weekly[String(dow)] : null;
  return Array.isArray(d) ? d : [];
}
function libhoursSchedule(cfg, which){
  if(which==="guest" && cfg.guest) return cfg.guest;
  return {weekly:cfg.weekly, exceptions:cfg.exceptions, ranges:cfg.ranges||[]};
}
JS;
}

/** Shared JS: libhoursClampMonth(y, m, ty, tm) -> {y, m}. Visitors may not view past the month one year after today's month (ty, tm; m is 0-11). Only the forward side is limited. Month arithmetic is done on y*12+m so December/January carry correctly. */
function libhours_limit_js() {
	return <<<'JS'
function libhoursClampMonth(y, m, ty, tm){
  var idx = y*12 + m, max = (ty+1)*12 + tm;
  if(idx > max) idx = max;
  return {y:Math.floor(idx/12), m:idx%12};
}
JS;
}

/**
 * Editor JS for holidays & special dates that cover several days. Dates are stepped as calendar
 * dates through Date.UTC (no local time, so daylight-saving changes cannot skip or repeat a day).
 *   libhoursDateList(from, to)   -> {error:""|"invalid"|"order"|"long", days, dates}; To empty = From. Max 366 days.
 *   libhoursExcExpand(entries)   -> {map, replaced}: [{from, to, value}] to the stored per-date map; later entries win.
 *   libhoursExcRuns(map)         -> [{start, end, value}]: consecutive dates with identical content, for display.
 */
function libhours_exc_js() {
	return <<<'JS'
function libhoursDateUtc(s){
  var m=/^(\d{4})-(\d{2})-(\d{2})$/.exec(s||"");if(!m)return null;
  var y=parseInt(m[1],10),mo=parseInt(m[2],10)-1,d=parseInt(m[3],10),t=Date.UTC(y,mo,d),x=new Date(t);
  if(x.getUTCFullYear()!==y||x.getUTCMonth()!==mo||x.getUTCDate()!==d)return null;
  return t;
}
function libhoursDateKey(t){var x=new Date(t),m=x.getUTCMonth()+1,d=x.getUTCDate();return x.getUTCFullYear()+"-"+(m<10?"0"+m:m)+"-"+(d<10?"0"+d:d);}
function libhoursDateList(from, to){
  var a=libhoursDateUtc(from),b=to?libhoursDateUtc(to):a;
  if(a===null||b===null)return {error:"invalid",days:0,dates:[]};
  var days=Math.round((b-a)/86400000)+1;
  if(days<1)return {error:"order",days:0,dates:[]};
  if(days>366)return {error:"long",days:days,dates:[]};
  var x=new Date(a),y=x.getUTCFullYear(),mo=x.getUTCMonth(),d=x.getUTCDate(),out=[];
  for(var i=0;i<days;i++)out.push(libhoursDateKey(Date.UTC(y,mo,d+i)));
  return {error:"",days:days,dates:out};
}
function libhoursExcExpand(entries){
  var map={},replaced=0;
  (entries||[]).forEach(function(e){
    var r=libhoursDateList(e.from,e.to);if(r.error)return;
    r.dates.forEach(function(k){if(map.hasOwnProperty(k))replaced++;map[k]=e.value;});
  });
  return {map:map,replaced:replaced};
}
function libhoursExcSig(v){
  if(v&&v.closed)return "c|"+(v.note||"");
  if(Array.isArray(v)&&v.length)return "h|"+v.map(function(b){return (b&&b.open)+"-"+(b&&b.close);}).join(",");
  return null;
}
function libhoursExcRuns(map){
  var out=[],last=null;
  Object.keys(map||{}).sort().forEach(function(k){
    var t=libhoursDateUtc(k),sig=libhoursExcSig(map[k]);if(t===null||sig===null)return;
    if(last&&last.sig===sig&&libhoursDateUtc(last.end)+86400000===t){last.end=k;return;}
    last={start:k,end:k,sig:sig,value:map[k]};out.push(last);
  });
  return out.map(function(r){return {start:r.start,end:r.end,value:r.value};});
}
JS;
}

add_shortcode( 'library_hours', 'libhours_shortcode' );

function libhours_shortcode( $atts ) {
	$atts = shortcode_atts( array( 'full' => '/hours/' ), $atts, 'library_hours' );
	$root = esc_url( rest_url( 'library-hours/v1/hours' ) );
	$cfg  = array( 'url' => $root, 'full' => esc_url( $atts['full'] ) );
	$config_js = '<script>window.LIBHOURS_CFG=' . wp_json_encode( $cfg ) . ';</script>';
	return libhours_compat_markup( libhours_widget_markup() ) . $config_js . libhours_widget_script();
}

function libhours_widget_markup() {
	return <<<'HTML'
<div class="libhours" aria-live="polite">
  <div class="libhours__note">Loading hours…</div>
</div>
<style>
  .libhours{--libhours-accent:#00539b;--libhours-open:#1a7f37;--libhours-closed:#b42318;--libhours-line:#e2e2e2;--libhours-text:#1a1a1a;--libhours-muted:#666;
    font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:var(--libhours-text);max-width:420px;border:1px solid var(--libhours-line);border-radius:10px;overflow:hidden;background:#fff}
  .libhours__head{padding:10px 16px;border-bottom:1px solid var(--libhours-line)}
  .libhours__status{display:flex;align-items:center;gap:8px;font-size:1.05rem;font-weight:700}
  .libhours__dot{width:10px;height:10px;border-radius:50%;flex:0 0 auto}
  .libhours.is-open .libhours__dot{background:var(--libhours-open)} .libhours.is-open .libhours__label{color:var(--libhours-open)}
  .libhours.is-closed .libhours__dot{background:var(--libhours-closed)} .libhours.is-closed .libhours__label{color:var(--libhours-closed)}
  .libhours__sub{margin-left:auto;font-size:.85rem;font-weight:400;color:var(--libhours-muted)}
  .libhours__list{list-style:none;margin:0;padding:2px 0}
  .libhours__row{display:flex;justify-content:space-between;padding:3px 16px;font-size:.9rem}
  .libhours__row.is-today{background:#f2f7fc;font-weight:700}
  .libhours__day{color:var(--libhours-text)} .libhours__time{color:var(--libhours-muted);font-variant-numeric:tabular-nums}
  .libhours__row.is-today .libhours__time{color:var(--libhours-text)}
  .libhours__foot{display:flex;flex-wrap:nowrap;align-items:flex-start;gap:.35em;border-top:.07em solid var(--libhours-line);background:#fafafa;padding:0 .55em .15em}
  .libhours .libhours__tabs{display:contents}
  .libhours .libhours__tab{box-sizing:border-box;flex:0 0 auto;width:auto;min-width:0;max-width:none;min-height:0;height:auto;margin:0;overflow:visible;border:.09em solid var(--libhours-line);border-top-color:transparent;background:#fff;color:var(--libhours-muted);font:inherit;font-size:.72em;line-height:1.3;text-align:center;white-space:nowrap;padding:.2em .6em .3em;border-radius:0 0 .5em .5em;cursor:pointer;box-shadow:none;transform:none}
  .libhours .libhours__tab:hover{background:#f2f7fc;color:var(--libhours-accent);border-color:var(--libhours-line);border-top-color:transparent;box-shadow:none;transform:none;text-decoration:none}
  .libhours .libhours__tab.is-on,.libhours .libhours__tab.is-on:hover{background:var(--libhours-accent);color:#fff;border-color:var(--libhours-accent);border-top-color:transparent}
  .libhours .libhours__tab:focus-visible{outline:.12em solid var(--libhours-accent);outline-offset:.12em}
  .libhours .libhours__all{flex:0 0 auto;margin-left:auto;align-self:flex-start;box-sizing:border-box;border-top:.09em solid transparent;padding:.2em 0 .3em;font-size:.72em;line-height:1.3;color:var(--libhours-accent);text-decoration:none;white-space:nowrap}
  .libhours__all:hover,.libhours__all:focus{text-decoration:underline}
  .libhours__note{padding:8px 16px;font-size:.8rem;color:var(--libhours-muted);border-top:1px solid var(--libhours-line);background:#fafafa}
</style>
HTML;
}

function libhours_widget_script() {
	$resolve = libhours_resolve_js();
	$compat  = libhours_compat_js();
	return <<<HTML
<script>
(function(){
"use strict";
$resolve
$compat
var mount=document.querySelector(".libhours");
if(!mount||!window.LIBHOURS_CFG)return;
var CFG=window.LIBHOURS_CFG, DATA=null, which="regular";
var DAYS=["Sunday","Monday","Tuesday","Wednesday","Thursday","Friday","Saturday"];
var s=new Date();
var bust=""+s.getUTCFullYear()+(s.getUTCMonth()+1)+s.getUTCDate()+s.getUTCHours();
var url=CFG.url+(CFG.url.indexOf("?")>-1?"&":"?")+"v="+bust;
fetch(url,{cache:"no-cache"}).then(function(r){if(!r.ok)throw 0;return r.json();}).then(function(d){DATA=d;render();}).catch(function(){
  mount.className="libhours";
  mount.innerHTML='<div class="libhours__note">Library hours are temporarily unavailable. Please call 508-286-3700.</div>';
  libhoursCompat(mount);
});
function esc(x){return String(x==null?"":x).replace(/[&<>"']/g,function(c){return{"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c];});}
function nowTZ(tz){var f=new Intl.DateTimeFormat("en-US",{timeZone:tz,hour12:false,year:"numeric",month:"2-digit",day:"2-digit",weekday:"short",hour:"2-digit",minute:"2-digit"});var p={};f.formatToParts(new Date()).forEach(function(x){p[x.type]=x.value;});var wd=["Sun","Mon","Tue","Wed","Thu","Fri","Sat"].indexOf(p.weekday);return{dateKey:p.year+"-"+p.month+"-"+p.day,dow:wd,minutes:(parseInt(p.hour,10)%24)*60+parseInt(p.minute,10)};}
function toMin(x){var a=x.split(":");return parseInt(a[0],10)*60+parseInt(a[1],10);}
function fmt(x){var m=toMin(x);if(m===0||m===1440)return"Midnight";if(m===720)return"Noon";var h=Math.floor(m/60),mm=m%60,ap=h<12?"am":"pm";h=h%12;if(h===0)h=12;return h+(mm?":"+(mm<10?"0"+mm:mm):"")+ap;}
function allDay(bl){return bl.length===1&&toMin(bl[0].open)===0&&toMin(bl[0].close)===1440;}
function render(){
  var cfg=DATA, sch=libhoursSchedule(cfg,which);
  var now=nowTZ(cfg.timezone||"America/New_York");
  var today=libhoursResolve(sch,now.dateKey,now.dow);
  var isOpen=false,closesAt=null,opensAt=null;
  today.blocks.forEach(function(b){var o=toMin(b.open),c=toMin(b.close);if(now.minutes>=o&&now.minutes<c){isOpen=true;closesAt=b.close;}if(!isOpen&&now.minutes<o&&opensAt===null)opensAt=b.open;});
  var lab,sub="";if(isOpen){lab="Open now";sub="Closes at "+fmt(closesAt);}else{lab="Closed now";if(opensAt!==null)sub="Opens at "+fmt(opensAt)+" today";else if(today.note)sub=today.note;}
  var rows="";
  for(var i=0;i<7;i++){var d=new Date(now.dateKey+"T00:00:00");d.setDate(d.getDate()+i);var key=d.getFullYear()+"-"+String(d.getMonth()+1).padStart(2,"0")+"-"+String(d.getDate()).padStart(2,"0");var dow=d.getDay();var info=libhoursResolve(sch,key,dow);var t=info.blocks.length?(allDay(info.blocks)?"Open 24 hours":info.blocks.map(function(b){return fmt(b.open)+" – "+fmt(b.close);}).join(", ")):(info.note?"Closed — "+info.note:"Closed");rows+='<li class="libhours__row'+(i===0?" is-today":"")+'"><span class="libhours__day">'+(i===0?"Today":DAYS[dow])+'</span><span class="libhours__time">'+t+'</span></li>';}
  var tabs=cfg.guest?('<div class="libhours__tabs" role="tablist" aria-label="Hours calendar">'
      +'<button type="button" role="tab" class="libhours__tab'+(which==="regular"?" is-on":"")+'" data-w="regular" aria-selected="'+(which==="regular")+'">Library Hours</button>'
      +'<button type="button" role="tab" class="libhours__tab'+(which==="guest"?" is-on":"")+'" data-w="guest" aria-selected="'+(which==="guest")+'">Guest Hours</button></div>'):'';
  var foot='<div class="libhours__foot">'+tabs+'<a class="libhours__all" href="'+esc(CFG.full)+'">View all hours</a></div>';
  mount.className="libhours "+(isOpen?"is-open":"is-closed");
  mount.innerHTML='<div class="libhours__head"><div class="libhours__status"><span class="libhours__dot"></span><span class="libhours__label">'+lab+'</span>'+(sub?'<span class="libhours__sub">'+esc(sub)+'</span>':'')+'</div></div><ul class="libhours__list">'+rows+'</ul>'+foot;
  libhoursCompat(mount);
  Array.prototype.forEach.call(mount.querySelectorAll(".libhours__tab"),function(b){b.addEventListener("click",function(){which=b.getAttribute("data-w");render();});});
}
})();
</script>
HTML;
}

/* ------------------------------------------------------------------
 *  Full-hours page  [library_hours_full]
 * ------------------------------------------------------------------ */

add_shortcode( 'library_hours_full', 'libhours_full_shortcode' );

function libhours_full_shortcode( $atts ) {
	$root      = esc_url( rest_url( 'library-hours/v1/hours' ) );
	$config_js = '<script>window.LIBHOURS_FULL=' . wp_json_encode( array( 'url' => $root ) ) . ';</script>';
	return libhours_compat_markup( libhours_full_markup() ) . $config_js . libhours_full_script();
}

function libhours_full_markup() {
	return <<<'HTML'
<div class="libhours-full" aria-live="polite"><p class="libhours-full__note">Loading hours…</p></div>
<style>
  .libhours-full{--acc:#00539b;--line:#e2e2e2;--muted:#666;--closed:#b42318;--today:#eef4fb;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#1a1a1a;max-width:780px}
  .libhours-full__bar{display:flex;align-items:center;gap:10px;margin-bottom:14px}
  .libhours-full__nav{border:1px solid var(--line);background:#fff;font:inherit;padding:6px 12px;border-radius:7px;cursor:pointer;color:var(--acc)}
  .libhours-full__nav:hover{background:#f2f7fc}
  .libhours-full__nav:disabled,.libhours-full__nav:disabled:hover{background:#f4f4f4;color:#595959;border-style:dashed;cursor:not-allowed;opacity:.75}
  .libhours-full__nav:focus-visible{outline:2px solid var(--acc);outline-offset:2px}
  .libhours-full__month{font-weight:700;font-size:1.2rem;flex:1;text-align:center}
  .libhours-full__tabs{display:flex;align-items:center;gap:6px;margin-bottom:12px}
  .libhours-full__tab{border:1px solid var(--line);background:#fff;color:var(--muted);font:inherit;padding:4px 12px;border-radius:999px;cursor:pointer}
  .libhours-full__tab.is-on{background:var(--acc);color:#fff;border-color:var(--acc)}
  .libhours-full__today{margin-left:auto;border:0;background:none;font:inherit;color:var(--acc);text-decoration:underline;cursor:pointer;padding:4px 2px;white-space:nowrap}
  .libhours-full__today:hover{text-decoration:none}
  .libhours-full__today:focus-visible{outline:2px solid var(--acc);outline-offset:2px}
  .libhours-full__scroll{overflow-x:auto;-webkit-overflow-scrolling:touch}
  .libhours-cal{border-collapse:collapse;width:100%;min-width:520px;table-layout:fixed}
  .libhours-cal caption{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
  .libhours-cal th{width:14.28%;font-size:.68rem;text-transform:uppercase;letter-spacing:.05em;font-weight:700;color:var(--muted);padding:6px 4px;text-align:center;border:1px solid var(--line);background:#fafafa}
  .libhours-cal th abbr{text-decoration:none;border:0;cursor:default}
  .libhours-cal td{border:1px solid var(--line);vertical-align:top;height:78px;padding:5px 7px;background:#fff}
  .libhours-cal td.empty{background:#999}
  .libhours-cal .num{display:block;font-size:.82rem;font-weight:700;line-height:1;margin-bottom:3px}
  .libhours-cal .hrs{display:block;font-size:.75rem;color:#333;line-height:1.3;font-variant-numeric:tabular-nums}
  .libhours-cal .cnote{display:block;font-size:.7rem;color:var(--muted);font-style:italic;line-height:1.25;margin-top:1px}
  .libhours-cal td.closed{background:#f4f4f4}
  .libhours-cal td.closed .hrs{color:var(--closed);font-weight:600}
  .libhours-cal td.today{background:var(--today);box-shadow:inset 0 0 0 2px var(--acc)}
  .libhours-cal td.today .num{color:var(--acc)}
  .libhours-full__legend{display:flex;gap:16px;flex-wrap:wrap;margin-top:10px;font-size:.78rem;color:var(--muted)}
  .libhours-full__legend span{display:inline-flex;align-items:center;gap:6px}
  .libhours-full__key{width:13px;height:13px;border-radius:3px;border:1px solid var(--line)}
  .libhours-full__key.k-today{background:var(--today);box-shadow:inset 0 0 0 2px var(--acc);border-color:var(--acc)}
  .libhours-full__key.k-closed{background:#f4f4f4}
  .libhours-full__note{color:var(--muted)}
  @media (max-width:520px){.libhours-cal td{height:64px}.libhours-cal .hrs,.libhours-cal .cnote{font-size:.7rem}}
</style>
HTML;
}

function libhours_full_script() {
	$resolve = libhours_resolve_js();
	$limit   = libhours_limit_js();
	$compat  = libhours_compat_js();
	return <<<HTML
<script>
(function(){
"use strict";
$resolve
$limit
$compat
var mount=document.querySelector(".libhours-full");
if(!mount||!window.LIBHOURS_FULL)return;
var CFG=window.LIBHOURS_FULL, DATA=null, which="regular";
var MONTHS=["January","February","March","April","May","June","July","August","September","October","November","December"];
var DAYS=["Sun","Mon","Tue","Wed","Thu","Fri","Sat"];
var view=new Date(); view.setDate(1);
function setView(y,m){var t=new Date(),c=libhoursClampMonth(y,m,t.getFullYear(),t.getMonth());view=new Date(c.y,c.m,1);}
var s=new Date();
var bust=""+s.getUTCFullYear()+(s.getUTCMonth()+1)+s.getUTCDate()+s.getUTCHours();
var url=CFG.url+(CFG.url.indexOf("?")>-1?"&":"?")+"v="+bust;
fetch(url,{cache:"no-cache"}).then(function(r){if(!r.ok)throw 0;return r.json();}).then(function(d){DATA=d;render();}).catch(function(){mount.innerHTML='<p class="libhours-full__note">Hours are temporarily unavailable. Please call 508-286-3700.</p>';libhoursCompat(mount);});
function esc(x){return String(x==null?"":x).replace(/[&<>"']/g,function(c){return{"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c];});}
function toMin(x){var a=x.split(":");return parseInt(a[0],10)*60+parseInt(a[1],10);}
function fmt(x){var m=toMin(x);if(m===0||m===1440)return"Midnight";if(m===720)return"Noon";var h=Math.floor(m/60),mm=m%60,ap=h<12?"am":"pm";h=h%12;if(h===0)h=12;return h+(mm?":"+(mm<10?"0"+mm:mm):"")+ap;}
function allDay(bl){return bl.length===1&&toMin(bl[0].open)===0&&toMin(bl[0].close)===1440;}
function key(d){return d.getFullYear()+"-"+String(d.getMonth()+1).padStart(2,"0")+"-"+String(d.getDate()).padStart(2,"0");}
var FULLDAYS=["Sunday","Monday","Tuesday","Wednesday","Thursday","Friday","Saturday"];
function render(){
  var cfg=DATA, sch=libhoursSchedule(cfg,which), hasGuest=!!cfg.guest;
  setView(view.getFullYear(),view.getMonth());
  var y=view.getFullYear(), mo=view.getMonth();
  var nowD=new Date(), atMax=(y*12+mo)>=((nowD.getFullYear()+1)*12+nowD.getMonth());
  var last=new Date(y,mo+1,0).getDate(), firstDow=new Date(y,mo,1).getDay(), todayKey=key(new Date());
  var tabs='<div class="libhours-full__tabs">'
      +(hasGuest?('<button type="button" class="libhours-full__tab'+(which==="regular"?" is-on":"")+'" data-w="regular">Library hours</button>'
      +'<button type="button" class="libhours-full__tab'+(which==="guest"?" is-on":"")+'" data-w="guest">Guest hours</button>'):'')
      +'<button type="button" class="libhours-full__today" data-today="1">Back to today</button></div>';
  var cells=[];
  for(var i=0;i<firstDow;i++)cells.push(0);
  for(var dn=1;dn<=last;dn++)cells.push(dn);
  while(cells.length%7!==0)cells.push(0);
  var body="";
  for(var wk=0;wk<cells.length;wk+=7){
    body+="<tr>";
    for(var c=0;c<7;c++){
      var day=cells[wk+c];
      if(!day){body+='<td class="empty"></td>';continue;}
      var d=new Date(y,mo,day), k=key(d), info=libhoursResolve(sch,k,d.getDay()), isOpen=info.blocks.length>0, isToday=k===todayKey;
      var hrs=isOpen?(allDay(info.blocks)?"Open 24 hours":info.blocks.map(function(b){return fmt(b.open)+"–"+fmt(b.close);}).join("<br>")):"Closed";
      var cnote=(!isOpen&&info.note)?'<span class="cnote" aria-hidden="true">'+esc(info.note)+'</span>':'';
      var aria=MONTHS[mo]+" "+day+", "+(isOpen?(allDay(info.blocks)?"open 24 hours":info.blocks.map(function(b){return fmt(b.open)+" to "+fmt(b.close);}).join(", ")):("closed"+(info.note?" — "+info.note:"")))+(isToday?", today":"");
      var cls="day"+(isOpen?"":" closed")+(isToday?" today":"");
      body+='<td class="'+cls+'" aria-label="'+esc(aria)+'"><span class="num" aria-hidden="true">'+day+'</span><span class="hrs" aria-hidden="true">'+hrs+'</span>'+cnote+'</td>';
    }
    body+="</tr>";
  }
  var thead="";for(var h=0;h<7;h++)thead+='<th scope="col"><abbr title="'+FULLDAYS[h]+'">'+DAYS[h]+'</abbr></th>';
  var legend='<div class="libhours-full__legend"><span><i class="libhours-full__key k-closed"></i>Closed</span><span><i class="libhours-full__key k-today"></i>Today</span></div>';
  mount.innerHTML=tabs
    +'<div class="libhours-full__bar"><button type="button" class="libhours-full__nav" data-nav="-1" aria-label="Previous month">&lsaquo; Prev</button>'
    +'<div class="libhours-full__month">'+MONTHS[mo]+' '+y+'</div>'
    +'<button type="button" class="libhours-full__nav" data-nav="1" aria-label="Next month"'+(atMax?' disabled':'')+'>Next &rsaquo;</button></div>'
    +'<div class="libhours-full__scroll"><table class="libhours-cal"><caption>Hours for '+MONTHS[mo]+' '+y+'</caption><thead><tr>'+thead+'</tr></thead><tbody>'+body+'</tbody></table></div>'
    +legend;
  libhoursCompat(mount);
  Array.prototype.forEach.call(mount.querySelectorAll(".libhours-full__nav"),function(b){b.addEventListener("click",function(){if(b.disabled)return;setView(view.getFullYear(),view.getMonth()+parseInt(b.getAttribute("data-nav"),10));render();});});
  Array.prototype.forEach.call(mount.querySelectorAll(".libhours-full__tab"),function(b){b.addEventListener("click",function(){which=b.getAttribute("data-w");render();});});
  var tb=mount.querySelector(".libhours-full__today");if(tb)tb.addEventListener("click",function(){var t=new Date();setView(t.getFullYear(),t.getMonth());render();});
}
})();
</script>
HTML;
}

/* ------------------------------------------------------------------ *
 *  Upgrade from earlier versions
 *  Runs on every load (uploading a new version over an old one does not fire activation).
 * ------------------------------------------------------------------ */

define( 'LIBHOURS_OLD_OPTION', 'mcw_library_hours' );
define( 'LIBHOURS_OLD_FILE', 'mcw-library-hours.php' );

add_action( 'plugins_loaded', 'libhours_upgrade', 1 );
add_action( 'admin_notices', 'libhours_old_copy_notice' );

function libhours_upgrade() {
	// An earlier copy that is still active was loaded before this hook fired.
	libhours_old_copy_loaded( function_exists( 'mcw_hours_get' ) );
	libhours_migrate();
	libhours_switch_off_old_copy();
	if ( ! libhours_old_copy_loaded() ) {
		libhours_compat_functions();
	}
}

/** True when an earlier copy's code is loaded in this request. Pass a value to set it. */
function libhours_old_copy_loaded( $set = null ) {
	static $loaded = false;
	if ( null !== $set ) { $loaded = (bool) $set; }
	return $loaded;
}

/** Copy the hours saved by an earlier version, once. The old option is left in place. */
function libhours_migrate() {
	if ( false !== get_option( LIBHOURS_OPTION ) ) { return false; }
	$old = get_option( LIBHOURS_OLD_OPTION );
	if ( false === $old ) { return false; }
	return add_option( LIBHOURS_OPTION, $old );
}

/** Active plugins (site and network) that are an earlier copy of this plugin. */
function libhours_old_copies() {
	$lists = array( get_option( 'active_plugins', array() ) );
	if ( is_multisite() ) {
		$lists[] = array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) );
	}
	$found = array();
	foreach ( $lists as $list ) {
		foreach ( (array) $list as $p ) {
			if ( is_string( $p ) && LIBHOURS_OLD_FILE === basename( $p ) && ! in_array( $p, $found, true ) ) {
				$found[] = $p;
			}
		}
	}
	return $found;
}

/** Switch off an earlier copy so the two never run together, and leave a one-time notice. */
function libhours_switch_off_old_copy() {
	$old = libhours_old_copies();
	if ( ! $old ) { return array(); }
	if ( ! function_exists( 'deactivate_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	deactivate_plugins( $old );
	update_option( 'libhours_old_copy_notice', 1 );
	return $old;
}

function libhours_old_copy_notice() {
	if ( ! get_option( 'libhours_old_copy_notice' ) || ! current_user_can( 'activate_plugins' ) ) { return; }
	delete_option( 'libhours_old_copy_notice' );
	echo '<div class="notice notice-info is-dismissible"><p><strong>Library Hours:</strong> the earlier copy of this plugin has been switched off, and your saved hours carry over. You can delete the earlier copy under Plugins: it is the Library Hours entry that is not active.</p></div>';
}

/* ------------------------------------------------------------------ *
 *  Names used by earlier versions
 * ------------------------------------------------------------------ */

// Option: reads and writes of the old option name use the current option.
add_filter( 'pre_option_' . LIBHOURS_OLD_OPTION, 'libhours_compat_option' );
add_filter( 'pre_update_option_' . LIBHOURS_OLD_OPTION, 'libhours_compat_update_option', 10, 2 );

function libhours_compat_option( $pre ) {
	$v = get_option( LIBHOURS_OPTION );
	return false === $v ? $pre : $v;
}

function libhours_compat_update_option( $value, $old_value ) {
	if ( false === get_option( LIBHOURS_OPTION ) ) { return $value; }
	update_option( LIBHOURS_OPTION, $value );
	return $old_value; // Unchanged, so the old option itself is not written.
}

// REST route.
add_action( 'rest_api_init', function () {
	if ( libhours_old_copy_loaded() ) { return; }
	register_rest_route( 'mcw-hours/v1', '/hours', libhours_rest_endpoints() );
} );

// Admin page address.
add_action( 'admin_init', 'libhours_compat_admin_redirect' );
add_action( 'admin_page_access_denied', 'libhours_compat_admin_redirect' );

function libhours_compat_admin_url() {
	$page = isset( $_GET['page'] ) ? $_GET['page'] : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( 'mcw-library-hours' !== $page || libhours_old_copy_loaded() ) { return ''; }
	return admin_url( 'admin.php?page=library-hours' );
}

function libhours_compat_admin_redirect() {
	$to = libhours_compat_admin_url();
	if ( '' !== $to ) {
		wp_safe_redirect( $to );
		exit;
	}
}

// PHP constant and functions.
function libhours_compat_functions() {
	if ( ! defined( 'MCW_HOURS_OPTION' ) ) { define( 'MCW_HOURS_OPTION', LIBHOURS_OLD_OPTION ); }
	if ( function_exists( 'mcw_hours_get' ) ) { return; }
	function mcw_hours_default() { return libhours_default(); }
	function mcw_hours_get() { return libhours_get(); }
	function mcw_hours_valid_time( $t ) { return libhours_valid_time( $t ); }
	function mcw_hours_valid_date( $d ) { return libhours_valid_date( $d ); }
	function mcw_hours_sanitize_weekly( $w ) { return libhours_sanitize_weekly( $w ); }
	function mcw_hours_sanitize_exceptions( $e ) { return libhours_sanitize_exceptions( $e ); }
	function mcw_hours_sanitize_ranges( $r ) { return libhours_sanitize_ranges( $r ); }
	function mcw_hours_sanitize_schedule( $s ) { return libhours_sanitize_schedule( $s ); }
	function mcw_hours_sanitize( $in ) { return libhours_sanitize( $in ); }
	function mcw_hours_regular( $opt ) { return libhours_regular( $opt ); }
	function mcw_hours_guest( $opt ) { return libhours_guest( $opt ); }
	function mcw_hours_resolve( $schedule, $date ) { return libhours_resolve( $schedule, $date ); }
	function mcw_hours_admin_page() { libhours_admin_page(); }
	function mcw_hours_editor_markup() { return libhours_editor_markup(); }
	function mcw_hours_resolve_js() { return libhours_resolve_js(); }
	function mcw_hours_limit_js() { return libhours_limit_js(); }
	function mcw_hours_exc_js() { return libhours_exc_js(); }
	function mcw_hours_shortcode( $atts ) { return libhours_shortcode( $atts ); }
	function mcw_hours_widget_markup() { return libhours_compat_markup( libhours_widget_markup() ); }
	function mcw_hours_widget_script() { return libhours_widget_script(); }
	function mcw_hours_full_shortcode( $atts ) { return libhours_full_shortcode( $atts ); }
	function mcw_hours_full_markup() { return libhours_compat_markup( libhours_full_markup() ); }
	function mcw_hours_full_script() { return libhours_full_script(); }
}

// CSS classes, element ids and CSS custom properties. The plugin's own styles use the new names;
// the old ones stay on the same elements for theme styles and scripts.
function libhours_compat_class_map() {
	return array(
		array( 'libhours', 'mcw-hours', false ),
		array( 'libhours-full', 'mcw-hours-full', false ),
		array( 'libhours-cal', 'mcw-cal', false ),
		array( 'libhours__', 'mcw-hours__', true ),
		array( 'libhours-full__', 'mcw-hf__', true ),
	);
}

/** Old class names for a list of new ones. */
function libhours_compat_classes( $names ) {
	$old = array();
	foreach ( $names as $n ) {
		foreach ( libhours_compat_class_map() as $m ) {
			if ( $m[2] ? 0 === strpos( $n, $m[0] ) : $n === $m[0] ) {
				$o = $m[1] . substr( $n, strlen( $m[0] ) );
				if ( ! in_array( $o, $names, true ) && ! in_array( $o, $old, true ) ) { $old[] = $o; }
				break;
			}
		}
	}
	return $old;
}

/** Add the old class names and element ids to markup, plus the old CSS custom properties. */
function libhours_compat_markup( $html ) {
	$ids  = array( 'libhours' => 'mcw-hours', 'libhours-full' => 'mcw-hours-full' );
	$html = preg_replace_callback( '/ class="([^"]*)"/', function ( $m ) use ( $ids ) {
		$names = preg_split( '/\s+/', trim( $m[1] ), -1, PREG_SPLIT_NO_EMPTY );
		$id    = '';
		foreach ( $ids as $new => $was ) {
			if ( in_array( $new, $names, true ) ) { $id = ' id="' . $was . '"'; }
		}
		return $id . ' class="' . implode( ' ', array_merge( $names, libhours_compat_classes( $names ) ) ) . '"';
	}, $html );
	return $html . '<style>.libhours.mcw-hours{--libhours-accent:var(--mcw-accent,#00539b);--libhours-open:var(--mcw-open,#1a7f37);--libhours-closed:var(--mcw-closed,#b42318);--libhours-line:var(--mcw-line,#e2e2e2);--libhours-text:var(--mcw-text,#1a1a1a);--libhours-muted:var(--mcw-muted,#666)}</style>';
}

/** Front-end JS: libhoursCompat(root) adds the old class names to root and everything in it; old JS globals. */
function libhours_compat_js() {
	return <<<'JS'
function libhoursCompat(root){
  var map=[["libhours","mcw-hours",0],["libhours-full","mcw-hours-full",0],["libhours-cal","mcw-cal",0],["libhours__","mcw-hours__",1],["libhours-full__","mcw-hf__",1]];
  var els=[root].concat(Array.prototype.slice.call(root.querySelectorAll("[class]")));
  els.forEach(function(el){
    var names=(el.getAttribute("class")||"").split(/\s+/).filter(function(n){return n;}),add=[];
    names.forEach(function(n){
      for(var i=0;i<map.length;i++){var m=map[i];if(m[2]?n.indexOf(m[0])===0:n===m[0]){var o=m[1]+n.slice(m[0].length);if(names.indexOf(o)<0&&add.indexOf(o)<0)add.push(o);break;}}
    });
    if(add.length)el.setAttribute("class",names.concat(add).join(" "));
  });
}
if(window.LIBHOURS_CFG&&!window.MCW_HOURS_CFG)window.MCW_HOURS_CFG=window.LIBHOURS_CFG;
if(window.LIBHOURS_FULL&&!window.MCW_HOURS_FULL)window.MCW_HOURS_FULL=window.LIBHOURS_FULL;
JS;
}
