// as seen on http://stackoverflow.com/questions/31326/is-there-a-browser-equivalent-to-ies-clearauthenticationcache
$(document).ready(function () {
    if (document.all && document.execCommand) {
        document.execCommand('ClearAuthenticationCache', 'false');
    } else {
        $.ajax({
            url: location.href,
            type: 'POST',
            username: '__LOGOUT__',
            password: '***********',
        });
    }
});
