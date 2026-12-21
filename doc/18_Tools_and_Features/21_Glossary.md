# Glossary

> [!CAUTION]
> To use this feature, please enable the `OpenDxpGlossaryBundle` in your `bundle.php` file and install it accordingly with the following command:
>
> `bin/console opendxp:bundle:install OpenDxpGlossaryBundle`

## General

The glossary module is a powerful tool making internal linking easy and smart.
In a special editor you can define your terms which are replaced automatically with a link to the defined page.

But the glossary is not only useful for internal linking, it's also perfect for explaining abbreviations.

## How it Works

<div class="inline-imgs">

Open the glossary editor ![Tools](../img/Icon_tools.png) **Tools -> Glossary** and define some terms.

</div>

Then you have to define one or more regions in your views, telling the glossary where you want it to replace your terms.

```twig
{% apply opendxp_glossary %}
<div>
    {{ opendxp_wysiwyg('content', { height: 200 }) }}
</div>
{% endapply %}
```

Now the output of the WYSIWYG field will look like this.

![Glossary frontend](../img/glossary_frontend.png)

And the HTML-markup will look like, below.

```html
<p>
    <abbr class="opendxp_glossary" title="Hypertext Preprocessor">PHP</abbr> is a widely used, general-purpose scripting language that was originally designed for web development to produce dynamic web pages. For this purpose, <abbr class="opendxp_glossary" title="Hypertext Preprocessor">PHP</abbr> code is embedded into the HTML source document and interpreted by a web server with a <abbr class="opendxp_glossary" title="Hypertext Preprocessor">PHP</abbr> processor module, which generates the web page&nbsp; document. As a general-purpose programming language, <abbr class="opendxp_glossary" title="Hypertext Preprocessor">PHP</abbr> code is processed by an interpreter application in command-line mode performing desired operating system operations and producing program output on its standard output channel. It may also function as a graphical application. <abbr class="opendxp_glossary" title="Hypertext Preprocessor">PHP</abbr> is available as a processor for most modern web servers and as standalone interpreter on most operating systems and computing platforms. You can <a class="opendxp_glossary" href="https://www.php.net/">download</a> it free at php.net.
</p>
```

## Terms

Every row in the glossary editor is a term:

- **Text**: The glossary looks for this text in the region.
- **Link**: The term links to this URL or document. A link that runs a script, such as `javascript:`, is ignored.
- **Abbr.**: The term gets an `<abbr>` element with this title.
- **Language** and **Site**: The term applies to this language or site only. An empty field applies to all of them.
- **case-sensitive**: The term matches only in the given case.
- **exact match**: The term matches only as a whole word.

A longer term wins over a shorter one inside it. With the terms "Donec vitae" and "Donec", the text "Donec vitae"
gets one link. A term stays unlinked on the page it links to.

## Limit the links

The option `limit` sets how often the glossary links each term in a region. Without it, every occurrence is linked.

```twig
{% apply opendxp_glossary({ limit: 1 }) %}
    {{ opendxp_wysiwyg('content') }}
{% endapply %}
```

## Blocked tags

A term inside one of these elements stays unlinked, at any depth. The configuration `opendxp_glossary.blocked_tags`
lists them:

```yaml
opendxp_glossary:
    blocked_tags: [
        'a', 'script', 'style', 'code', 'pre', 'textarea', 'acronym',
        'abbr', 'option', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'
    ]
```

Links are always blocked. So are `script`, `style`, `title`, `noscript` and other elements with raw text content.

> **Note**   
> Since the glossary depends on languages you'll have to register a language first.

[Read more about this topic here.](../06_Multi_Language_i18n/02_Localize_your_Documents.md)
