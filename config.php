<?php

return [
    // Pages read in one audit. More pages take longer.
    'max_pages' => 50,

    // Links and images checked in one audit.
    'max_links' => 200,

    // Requests at the same time. Keep it low: the site being checked has other visitors.
    'at_once' => 5,

    // Seconds to wait for one page.
    'timeout' => 15,

    // true lets the tool open localhost and private addresses, so you can check a site
    // before it goes live. Keep it false on a public server, or strangers can use
    // the tool to look around your network.
    'allow_local' => false,

    // Audits one visitor can start in an hour, for a public server. 0 means no limit.
    // Everyone together gets six times as many.
    'audits_per_hour' => (int) getenv('AUDITS_PER_HOUR'),

    // Lighthouse needs one of these two. The Speed screen shows the same steps.
    // 1. Run "npm install" in this folder. It then runs on this computer, without a key,
    //    and can also test local sites. The path is only for a copy that is somewhere else.
    'lighthouse' => getenv('LIGHTHOUSE_PATH') ?: '',

    // 2. A free PageSpeed Insights key, and Google runs it. Set it as PAGESPEED_KEY,
    //    so it doesn't end up on GitHub with this file.
    //    https://developers.google.com/speed/docs/insights/v5/get-started
    'pagespeed_key' => getenv('PAGESPEED_KEY') ?: '',
];
