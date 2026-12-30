<?php

// A small website with known mistakes, for the tests and the demo.
// /good/ on port 8191 has none. Everything else belongs to the shop on port 8190.

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$host = $_SERVER['HTTP_HOST'];
$root = "http://$host";
$good = str_ends_with($host, ':8191');

const STYLE = '<style>body{margin:0;background:#FBF6EE;color:#3A2214;font:17px/1.6 Georgia,serif}nav{padding:14px 18px;background:#7B2D16}nav a{margin-right:12px;color:#FFE9C9;font-family:sans-serif;font-size:15px}h1,h2,h4,p,form,body>a{margin:14px 18px}h1,h2{font-size:34px;line-height:1.15}img{display:block;width:100%;height:auto}body>a{display:inline-block;color:#7B2D16}</style>';

function page(string $head, string $body, string $lang = 'en'): void
{
    header('Content-Type: text/html; charset=utf-8');
    $viewport = '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo "<!DOCTYPE html><html" . ($lang ? " lang=\"$lang\"" : '') . "><head><meta charset=\"utf-8\">" . (str_contains($head, 'viewport') ? '' : $viewport) . STYLE . "$head</head><body>$body</body></html>";
}
function image(int $bytes): void
{
    header('Content-Type: image/jpeg');
    header("Content-Length: $bytes");
    // a real picture, made as heavy as the test needs
    if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') echo str_pad(file_get_contents(__DIR__ . '/spices.jpg'), $bytes, 'x');
}

if ($good) {
    $pages = ['/' => 'Kerala spices, packed in Kozhikode', '/pepper' => 'Black pepper from Wayanad', '/about' => 'The family behind the shop'];
    if (isset($pages[$path])) {
        page("<title>{$pages[$path]} | Good Shop</title><meta name=\"description\" content=\"{$pages[$path]}. Fresh from the farm, sent the same day to any town in India.\"><link rel=\"canonical\" href=\"$root$path\">",
            "<h1>{$pages[$path]}</h1><nav><a href=\"/\">Home</a> <a href=\"/pepper\">Pepper</a> <a href=\"/about\">About</a></nav><h2>Fresh</h2><img src=\"/photo.jpg\" alt=\"Pepper drying in the sun\" width=\"400\" height=\"300\"><label>Town <input name=\"town\"></label><button>Search</button>");
    } elseif ($path === '/photo.jpg') image(50_000);
    elseif ($path === '/robots.txt') { header('Content-Type: text/plain'); echo "User-agent: *\nDisallow: /cart\n\nSitemap: $root/sitemap.xml\n"; }
    elseif ($path === '/sitemap.xml') { header('Content-Type: application/xml'); echo '<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . implode('', array_map(fn($one) => "<url><loc>$root$one</loc></url>", array_keys($pages))) . '</urlset>'; }
    else { http_response_code(404); page('<title>Not found</title>', '<h1>Not found</h1>'); }
    return true;
}

$menu = '<nav><a href="/">Home</a> <a href="/shop">Shop</a> <a href="/pepper">Pepper</a> <a href="/cardamom">Cardamom</a> <a href="/about">About</a> <a href="/contact">Contact</a> <a href="/old-offers">Offers</a> <a href="https://facebook.com.invalid/"><i class="icon"></i></a></nav>';
$canonical = fn(string $path) => "<link rel=\"canonical\" href=\"https://malabar-spice.webdesign-demo.invalid$path\">";
switch ($path) {
    case '/':
        page('<title>Home</title>' . $canonical('/') . '<script src="/js/jquery.js"></script><script src="/js/slider.js"></script><script type="application/ld+json">{"@type": "Store", "name": "Malabar",}</script>',
            "$menu<h1></h1><h2>Spices from the hills</h2><h4>Packed the day you order</h4><img src=\"/img/banner.jpg\"><img src=\"/img/pepper.jpg\" alt=\"IMG_2041.jpg\"><p>Whole spices from Wayanad and Idukki.</p><a href=\"#\">Watch the film</a> <a href=\"http://localhost/malabar/wholesale\">Wholesale prices</a>");
        break;
    case '/shop':
        page('<title>Buy whole spices online from Kerala: pepper, cardamom, cloves, cinnamon and nutmeg | Malabar Spice House</title><meta name="description" content="Whole spices from Kerala.">' . $canonical('/shop'),
            "$menu<h1>Shop</h1><h1>Popular</h1><img src=\"/img/clove.jpg\"><img src=\"/img/missing.jpg\" alt=\"Cloves in a bowl\"><a href=\"/nutmeg\">Nutmeg</a> <a href=\"/moved\">New arrivals</a>");
        break;
    case '/pepper': case '/cardamom':
        page('<title>Spices | Malabar Spice House</title><meta name="description" content="Whole spices from Kerala.">' . $canonical($path), "$menu<h1>" . ucfirst(trim($path, '/')) . "</h1><h2>Grown in Wayanad</h2><img src=\"/img/pepper.jpg\" alt=\"Black pepper drying on a mat\" width=\"600\" height=\"400\"><p>Dried in the sun for five days.</p>");
        break;
    case '/about':
        page('<title>Our story | Malabar Spice House</title><meta name="description" content="Three generations of one family, buying straight from farmers in Wayanad and Idukki since 1974."><meta name="viewport" content="width=device-width, user-scalable=no">' . $canonical($path), "$menu<h1>Our story</h1><p>Since 1974.</p>", '');
        break;
    case '/contact':
        page('<title>Contact | Malabar Spice House</title><meta name="description" content="Call, write or visit the shop on SM Street in Kozhikode. Open every day from nine to eight.">' . $canonical($path), "$menu<h1>Contact</h1><form><input name=\"name\" placeholder=\"Your name\"><input name=\"phone\" placeholder=\"Phone\"><textarea name=\"message\"></textarea><button><i class=\"send\"></i></button></form>");
        break;
    case '/thanks':
        page('<title>Thank you | Malabar Spice House</title><meta name="robots" content="noindex">', "$menu<h1>Thank you</h1>");
        break;
    case '/new-arrivals':
        page('<title>New arrivals | Malabar Spice House</title><meta name="description" content="The first cardamom of the season and this year’s cloves, fresh from the hills of Idukki.">' . $canonical($path), "$menu<h1>New arrivals</h1>" . str_repeat('<p>Fresh cardamom from Idukki, graded by hand and packed the same day.</p>', 220));
        break;
    case '/moved': header("Location: $root/new-arrivals", true, 301); break;
    case '/img/banner.jpg': image(1_840_000); break;
    case '/img/pepper.jpg': case '/img/clove.jpg': image(90_000); break;
    case '/robots.txt': header('Content-Type: text/plain'); echo "User-agent: *\nDisallow: /cart\nSitemap: https://old-client.invalid/sitemap.xml\n"; break;
    default: http_response_code(404); page('<title>Not found</title>', '<h1>Not found</h1>');
}
return true;
