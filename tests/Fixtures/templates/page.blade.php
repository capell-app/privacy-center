<html>
<head>
    <script src="/build/app.js"></script>
    <script
        src="https://analytics.example.net/tag.js"
        async
    ></script>
    <script
        type="text/plain"
        data-capell-consent="analytics"
        data-src="https://stats.example.org/a.js"
    ></script>
    <script
        type="text/plain"
        data-capell-consent="made-up"
        src="https://odd.example.com/x.js"
    ></script>
    <script
        src="//cdn.example.io/lib.js"
        data-capell-consent="marketing"
    ></script>
    <script>
        window.inline = 1
    </script>
</head>
<body>
    <iframe
        data-capell-consent="youtube"
        data-src="https://www.youtube.com/embed/abc"
    ></iframe>
    <iframe
        src="https://maps.example.com/embed"
        width="100"
    ></iframe>
    <iframe src="https://app.example.test/internal"></iframe>
    <script src="{{ $widgetUrl }}"></script>
</body>
</html>
