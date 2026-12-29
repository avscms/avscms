<?php
define('_VALID', true);
require 'include/config.php';
require 'include/function_global.php';
require 'include/function_smarty.php';
require 'classes/pagination.class.php';

function videos_endpoint_pagination_link($pagination, $base, $index = 3)
{
	$total_pages = $pagination->getTotalPages();
	$current_page = $pagination->getPage();
	$trailing_threshold = $total_pages-($index+3);
	$page_link = $pagination->getPagination($base, NULL, $index);

	if (!$page_link || $total_pages <= (($index*2)+3) || $current_page > $trailing_threshold) {
		return $page_link;
	}

	$url = $pagination->stripPageNew($base);
	$separator = (strstr($url, '?')) ? '&' : '?';
	$output = array();
	$prev_page = ( $current_page > 1 ) ? $current_page - 1: 1;
	$next_page = $current_page+1;
	$window_start = ( $current_page > $index ) ? $current_page-$index : 1;
	$window_end = ( ($current_page+$index) < $total_pages ) ? $current_page+$index : $total_pages;

	if ( $current_page != 1 ) {
		$output[] = '<li class="page-item"><a class="page-link" href="' .htmlspecialchars($url . $separator. 'page=' .$prev_page, ENT_QUOTES, 'UTF-8'). '"' .$pagination->getID($prev_page, 'prev_page'). '><i class="fas fa-caret-left"></i></a></li>';
	}
	if ( $total_pages > (($index*2)+3) && $current_page >= ($index+3) ) {
		$output[] = '<li class="page-item d-none d-md-inline"><a class="page-link" href="' .htmlspecialchars($url . $separator. 'page=1', ENT_QUOTES, 'UTF-8'). '"' .$pagination->getID(1). '>1</a></li>';
		$output[] = '<li class="page-item d-none d-md-inline"><a class="page-link" href="' .htmlspecialchars($url . $separator. 'page=2', ENT_QUOTES, 'UTF-8'). '"' .$pagination->getID(2). '>2</a></li>';
	}
	if ( $current_page > $index+3 ) {
		$output[] = '<li class="page-item disabled d-none d-md-inline"><span>&nbsp;...&nbsp;</span></li>';
	}
	for ( $i=$window_start; $i<=$window_end; $i++ ) {
		if ( $current_page == $i ) {
			$output[] = '<li class="page-item active" aria-current="page"><span class="page-link">' .$current_page. '</span></li>';
		} else {
			$output[] = '<li class="page-item d-none d-md-inline"><a class="page-link" href="' .htmlspecialchars($url . $separator . 'page=' .$i, ENT_QUOTES, 'UTF-8'). '"' .$pagination->getID($i). '>' .$i. '</a></li>';
		}
	}

	$last_rendered_page = $window_end;
	$tail_pages = array();
	foreach (array($total_pages-2, $total_pages-1, $total_pages) as $tail_page) {
		if ($tail_page > $last_rendered_page) {
			$tail_pages[] = $tail_page;
		}
	}
	if ($tail_pages) {
		if ($tail_pages[0] > ($last_rendered_page+1)) {
			$output[] = '<li class="page-item disabled d-none d-md-inline"><span>&nbsp;...&nbsp;</span></li>';
		}
		foreach ($tail_pages as $tail_page) {
			$output[] = '<li class="page-item d-none d-md-inline"><a class="page-link" href="' .htmlspecialchars($url . $separator. 'page=' .$tail_page, ENT_QUOTES, 'UTF-8'). '"' .$pagination->getID($tail_page). '>' .$tail_page. '</a></li>';
		}
	}

	if ( $current_page != $total_pages ) {
		$output[] = '<li class="page-item"><a class="page-link prevnext" href="' .htmlspecialchars($url . $separator. 'page=' .$next_page, ENT_QUOTES, 'UTF-8'). '"' .$pagination->getID($next_page, 'next_page'). '><i class="fas fa-caret-right"></i></a></li>';
	}

	return implode('', $output);
}

$listingPath = trim(explode('?', $_SERVER['REQUEST_URI'], 2)[0], '/');
$segments = explode('/', $listingPath);
if (count($segments) > 2) {
    SiteCanonical::missing();
}
$slug = rawurldecode($segments[1] ?? '');
$cat_id = null;
$cat_endpoint = null;
if ($slug !== '') {
    $rs = $conn->execute('SELECT * FROM channel WHERE slug = ? LIMIT 1', [$slug]);
    if (!$rs || $rs->EOF) {
        SiteCanonical::missing();
    }
    $slug = $rs->fields['slug'];
    $cat_id = $rs->fields['CHID'];
    $cat_endpoint = $rs->fields['endpoint'] ?? null;
}
SiteCanonical::category($slug);

$type	= ( $config['show_private_videos'] == '0' ) ? 'public' : NULL;
$type    = ( isset($_GET['type']) && ($_GET['type'] == 'private' or $_GET['type'] == 'public' or $_GET['type'] == 'featured') ) ? $_GET['type'] : $type;
$quality = ( isset($_GET['q']) && ($_GET['q'] == 'all' or $_GET['q'] == 'hd' ) ) ? $_GET['q'] : $quality;

if ($cat_id) {
	$category  = $cat_id;
} else {
	$category       = ( isset($_GET['c']) ) ? intval($_GET['c']) : 0;
}
$categories     = get_categories();
$orders         = array('bw', 'mr', 'mv', 'tr', 'md', 'tf', 'lg');
$order          = ( isset($_GET['o']) && in_array($_GET['o'], $orders) ) ? $_GET['o'] : 'mr';
$timeframes     = array('t', 'w', 'm', 'a');
$timeframe      = ( isset($_GET['t']) && in_array($_GET['t'], $timeframes) ) ? $_GET['t'] : 'a';

$sql_add        = NULL;
$sql_add_count  = NULL;
$sql_delim      = ' WHERE ';
$title_t        = NULL;
$title_c        = NULL;
$title_o        = NULL;
$title_p        = NULL;

if ( $type != '' ) {
    $title_p        = ' '.ucfirst(($type == 'private') ? $lang['global.private'] : $lang['global.public']);
    $sql_add        = $sql_delim. " type = '" .$type. "'";
    $sql_add_count  = $sql_delim. " type = '" .$type. "'";
    $sql_delim      = ' AND';
}

if ( $type == 'featured' ) {
	$title_p        =  ' '.$lang['global.featured'];
	$sql_delim      = ' WHERE ';	
    $sql_add        = $sql_delim. " featured = 'yes'";
    $sql_add_count  = $sql_delim. " featured = 'yes'";
    $sql_delim      = ' AND';	
}

if ( $quality == 'hd' ) {	
    $sql_add        .= $sql_delim. " hd = '1'";
    $sql_add_count  .= $sql_delim. " hd = '1'";
    $sql_delim      = ' AND';	
}

switch ( $timeframe ) {
    case 't':
        $title_t         = $lang['global.todays'];
        $sql_add        .= $sql_delim. " DATE_FORMAT(adddate, '%y-%m-%d') = DATE_FORMAT(NOW(), '%y-%m-%d')";
        $sql_add_count  .= $sql_delim. " DATE_FORMAT(adddate, '%y-%m-%d') = DATE_FORMAT(NOW(), '%y-%m-%d')";
        $sql_delim       = ' AND';
        break;
    case 'w':
        $title_t         = $lang['global.this_weeks'];
        $sql_add        .= $sql_delim. " DATE_FORMAT(adddate, '%y-%u') = DATE_FORMAT(NOW(), '%y-%u')";
        $sql_add_count  .= $sql_delim. " DATE_FORMAT(adddate, '%y-%u') = DATE_FORMAT(NOW(), '%y-%u')";
        $sql_delim       = ' AND';
        break;
    case 'm':
        $title_t         = $lang['global.this_months'];
        $sql_add        .= $sql_delim. " DATE_FORMAT(adddate, '%m') = DATE_FORMAT(NOW(), '%m')";
        $sql_add_count  .= $sql_delim. " DATE_FORMAT(adddate, '%m') = DATE_FORMAT(NOW(), '%m')";
        $sql_delim       = ' AND';
        break;
}

if ( $category ) {
    $sql_add        .= $sql_delim. " (channel = " .intval($category). " OR VID IN (SELECT vid FROM video_import_categories WHERE category=" .intval($category). "))" ;
    $sql_add_count  .= $sql_delim. " (channel = " .intval($category). " OR VID IN (SELECT vid FROM video_import_categories WHERE category=" .intval($category). "))" ;
    $sql_delim       = ' AND';
    foreach ( $categories as $categ ) {
        if ( $categ['CHID'] == $category ) {
            $title_c = ' ' .$categ['name'];
            break;
        }
    }
}

$sql_add       .= $sql_delim . " active = '1'";
$sql_add_count .= $sql_delim . " active = '1'";

switch ( $order ) {
    case 'bw':
        $title_o  = ' '.$lang['global.being_watched'];
        $sql_add .= ' ORDER BY viewtime DESC';
        break;
    case 'mr':
        $title_o  = ' '.$lang['global.most_recent'];
        $sql_add .= ' ORDER BY addtime DESC';
        break;
    case 'mv':
        $title_o  = ' '.$lang['global.most_viewed'];
        $sql_add .= ' ORDER BY viewnumber DESC';
        break;
    case 'tr':
        $title_o  = ' '.$lang['global.top_rated'];
        $sql_add .= ' ORDER BY rate DESC';
        break;
    case 'md':
        $title_o  = ' '.$lang['global.most_commented'];
        $sql_add .= ' ORDER BY com_num DESC';
        break;
    case 'tf':
        $title_o  = ' '.$lang['global.top_favorites'];
        $sql_add .= ' ORDER BY fav_num DESC';
        break;
    case 'lg':
		$title_o  = ' '.$lang['global.longest'];
        $sql_add .= ' ORDER BY duration DESC';
        break;		
}

if( !$cat_endpoint ) {
	$sql            = "SELECT count(VID) AS total_videos FROM video" .$sql_add_count;
	$rsc            = $conn->execute($sql);
	$total          = $rsc->fields['total_videos'];
	$pagination     = new Pagination($config['videos_per_page']);
	$limit          = $pagination->getLimit($total);
	$sql            = "SELECT * FROM video" .$sql_add. " LIMIT " .$limit;
	$rs             = $conn->execute($sql);
	$videos         = $rs->getrows();

	if ($slug) {
        	$page_link      = $pagination->getPagination('videos/'.$slug);
        	$smarty->assign('base', 'videos/'.$slug);
	} else {
        	$page_link      = $pagination->getPagination('videos');
        	$smarty->assign('base', 'videos');
	}

	$start_num      = $pagination->getStartItem();
	$end_num        = $pagination->getEndItem();
} else {
	$endpoint_params = array();
	$endpoint_allowed_params = array('page', 'type', 'q', 'o', 't');

	foreach ($endpoint_allowed_params as $param) {
		if (isset($_GET[$param])) {
			$endpoint_params[$param] = $_GET[$param];
		}
	}

	$endpoint_query = http_build_query($endpoint_params);
	$endpoint_url = $cat_endpoint;

	if ($endpoint_query !== '') {
		$endpoint_url .= (str_contains($cat_endpoint, '?')) ? '&' : '?';
		$endpoint_url .= $endpoint_query;
	}

	//die();
	$ch = curl_init( $endpoint_url );
	//curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
	curl_setopt($ch, CURLOPT_HTTPHEADER, [ 'Accept: application/json' ]);
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
	$response = curl_exec($ch);
	curl_close($ch);
	//echo '<!-- ' . $response . ' -->';
	$response = json_decode( $response, true );
	$videos = (isset($response['videos']) && is_array($response['videos'])) ? $response['videos'] : array();

	foreach( $videos as &$v ) {
		$v['VID'] = (int)$v['VID'] + 400000;
	}

	$total = (isset($response['pagination']['total_items'])) ? (int)$response['pagination']['total_items'] : count($videos);
	$page_items = $response['pagination']['page_items'];
	$current_page = 1;

	if (isset($response['pagination']['current_page']) && (int)$response['pagination']['current_page'] > 0) {
		$current_page = (int)$response['pagination']['current_page'];
	} elseif (isset($response['pagination']['page']) && (int)$response['pagination']['page'] > 0) {
		$current_page = (int)$response['pagination']['page'];
	} elseif (isset($response['pagination']['offset']) && $page_items > 0) {
		$current_page = (int) floor(((int)$response['pagination']['offset']) / $page_items) + 1;
	}

	$pagination     = new Pagination($page_items, (int)$current_page);
	$pagination->getLimit($total);

	$start_num      = (isset($response['pagination']['start_item']))
		? (int)$response['pagination']['start_item']
		: $pagination->getStartItem();
	$end_num	= (isset($response['pagination']['end_item']))
		? (int)$response['pagination']['end_item']
		: $pagination->getEndItem();

	$page_link = videos_endpoint_pagination_link($pagination, 'videos/'.$slug);
	$smarty->assign('base', 'videos/'.$slug);
}

$acceptHeader = $_SERVER['HTTP_ACCEPT'] ?? '';
if( str_contains($acceptHeader, 'application/json') ) {
	$pageData = (object) [];
	$pageData->pagination = $pagination;
	$pageData->videos = (array)$videos;
	echo json_encode( $pageData );
	exit();
}

//if ($slug) {
//	$page_link      = $pagination->getPagination('videos/'.$slug);	
//	$smarty->assign('base', 'videos/'.$slug);
//} else {
//	$page_link      = $pagination->getPagination('videos');
//	$smarty->assign('base', 'videos');
//}

//$start_num      = $pagination->getStartItem();
//$end_num        = $pagination->getEndItem();

$title              = $title_t . $title_o . $title_c . (($config['BASE_URL'] == 'https://animalpornrocks.com') ? ' Aniaml Porn ' : '') . $title_p;
$self_title         = $title . $seo['videos_title'];
$self_description   = $title . $seo['videos_desc'];
$self_keywords      = $title . $seo['videos_keywords'];

$smarty->assign('errors',$errors);
$smarty->assign('messages',$messages);
$smarty->assign('menu', 'videos');
$smarty->assign('categories', $categories);
$smarty->assign('type', $type);
$smarty->assign('videos', $videos);
$smarty->assign('videos_total', $total);
$smarty->assign('start_num', $start_num);
$smarty->assign('end_num', $end_num);
$smarty->assign('page_link', $page_link);
$smarty->assign('category', $category);
$smarty->assign('quality', $quality);
$smarty->assign('timeframe', $timeframe);
$smarty->assign('order', $order);
$smarty->assign('title', $title);
$smarty->assign('self_title', $self_title);
$smarty->assign('self_description', $self_description);
$smarty->assign('self_keywords', $self_keywords);
$smarty->loadFilter('output', 'trimwhitespace');
$smarty->display('header.tpl');
$smarty->display('videos.tpl');
$smarty->display('footer.tpl');
?>
