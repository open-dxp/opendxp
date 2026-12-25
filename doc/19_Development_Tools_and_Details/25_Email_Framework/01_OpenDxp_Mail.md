# OpenDXP Mail

The `OpenDxp\Mail` Class extends the [`Symfony\Component\Mime\Email`](https://symfony.com/doc/current/mailer.html#email-addresses)
Class and adds some features for the usage with OpenDXP.

If email settings are configured in your `config/config.yaml` then on initializing
`OpenDxp\Mail` object, these settings applied automatically. It is required to configure [email settings](./README.md#general-information) prior to using OpenDxp\Mail.

The `OpenDxp\Mail` Class automatically takes care of the nasty stuff (embedding CSS,
normalizing URLs and Twig expressions ...). Note that all CSS files are embedded
to the html with a `<style>` tag because the image paths are also normalized.

## Useful Methods

| Method                            | Description                                                                                                                                                                                                       |
|-----------------------------------|-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| disableLogging()                  | Disables email logging - by default it is enabled                                                                                                                                                                 |
| addSensitiveValues(...$values) | Shows the values as `***` in the email log. Add other forms of a value as well, for example the url-encoded one. A mail resent from the email log contains `***` instead of the values |
| isOnBlocklist(Address) | Static helper that tells whether an address is on the email blocklist |
| wasBlocked() | Tells whether the last `send()` sent nothing because all recipients are on the email blocklist |
| setParams(array)                  | Sets the parameters to the request object and the Twig engine                                                                                                                                                     |
| setParam($key, $value)            | Sets a single parameter to the request object and the Twig engine                                                                                                                                                 |
| isValidEmailAddress(emailAddress) | Static helper to validate a email address                                                                                                                                                                         |
| setDocument(Document_Email)       | Sets the email document                                                                                                                                                                                           |
| getDocument()                     | Returns the Document                                                                                                                                                                                              |
| getSubjectRendered()              | Renders the content as a Twig template with the provided params and returns the resulting Subject                                                                                                                 |
| getBodyHtmlRendered()             | Renders the content as a Twig template with the content and returns the resulting HTML                                                                                                                            |
| getBodyTextRendered()             | Renders the content as a Twig template with the content and returns the resulting text if a text was set with `$mail->text()`. If no text was set, a text version on the html email will be automatically created |

## Usage Example

```php
$params = ['firstName' => 'Pim', 'lastName' => 'Core', 'product' => 73613];

//sending an email document (opendxp document)
$mail = new \OpenDxp\Mail();
$mail->to('example@opendxp.io');
$mail->setDocument('/email/myemaildocument');
$mail->setParams($params);
$mail->send();


// sending a text-mail

$mail = new \OpenDxp\Mail();
$mail->to('example@opendxp.io');
$mail->text("This is just plain text");
$mail->send();

// Sending a rich text (HTML) email with Twig expressions
$mail = new \OpenDxp\Mail();
$mail->to('example@opendxp.io');
$mail->bcc("bcc@opendxp.io");
$mail->setParams([
    'myParam' => 'Just a simple text'
]);
$mail->html("<b>some</b> rich text: {{ myParam }}");
$mail->send();

//adding an asset as attachment
if($asset instanceof Asset) {
   $mail->attach($asset->getData(), $asset->getFilename(), $asset->getMimeType());
}

//Embedding Images
$mail = new \OpenDxp\Mail();
$mail->to('example@opendxp.io');

$mail->embed($asset->getData(), 'logo', $asset->getMimeType());
//or
$mail->embedFromPath($asset->getRealFullPath(), 'logo', $asset->getMimeType());

$mail->html("Embedded Image: <img src='cid:logo'>"); //image name(passed second argument in embed) as ref
$mail->send();
```
