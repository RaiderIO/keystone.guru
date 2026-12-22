export interface EnemyCanvasStyle {
    /** Null when transparent. */
    outerBackgroundColor: string | null;
    /** Null when transparent. */
    innerBackgroundColor: string | null;
    innerImageUrl: string | null;
    /** 'cover' or 'contain'. */
    innerImageFit: string;
    /** A CanvasRenderingContext2D globalCompositeOperation. */
    innerImageBlendMode: string;
    /** Null when transparent or when there is no content element. */
    contentBackgroundColor: string | null;
    /** 'cover' or 'contain'. */
    contentImageFit: string;
    /** A CanvasRenderingContext2D globalCompositeOperation. */
    contentImageBlendMode: string;
    /** The state border (dangerous, patrol, ...) in CSS pixels; 0 when there is none. */
    innerBorderWidth: number;
    innerBorderColor: string | null;
    innerBorderDashed: boolean;
    textColor: string | null;
    textFontStyle: string;
    textFontWeight: string;
    textFontFamily: string;
    /** The ::before content of the text element (an icon font glyph), or null. */
    textGlyph: string | null;
}

/** A badge or the selection halo. */
export interface EnemyCanvasBoxStyle {
    /** Border box, in CSS pixels. */
    width: number;
    height: number;
    backgroundColor: string | null;
    borderWidth: number;
    borderColor: string | null;
    borderDashed: boolean;
    borderRadius: number;
    imageUrl: string | null;
    /** Computed background-position, e.g. '-22px 0px' or '50% 50%'. */
    imagePosition: string;
    /** Computed background-size, e.g. 'auto', 'contain' or '16px 16px'. */
    imageSize: string;
}

/**
 * Reads how the stylesheets paint an enemy, so the canvas renderer can draw it without a second copy
 * of those colours and images in JavaScript. A hidden element tree shaped like the DOM enemy icon
 * (outer > inner > content > text) is given the classes the DOM icon would get, and its computed
 * style is read back once per distinct class combination. Badges and the selection halo are read
 * the same way from a standalone box element.
 */
export class EnemyCanvasStyleProbe {

    declare _parentElement: HTMLElement | null;
    declare _cache: Record<string, EnemyCanvasStyle>;
    declare _boxCache: Record<string, EnemyCanvasBoxStyle>;
    declare _root: HTMLElement | null;
    /** These five are created together with _root, before the first read */
    declare _outer: HTMLElement;
    declare _inner: HTMLElement;
    declare _content: HTMLElement;
    declare _text: HTMLElement;
    declare _box: HTMLElement;

    /**
     * @param parentElement Where the hidden probe tree is attached; defaults to the body.
     */
    constructor(parentElement: HTMLElement | null = null) {
        this._parentElement = parentElement;
        this._cache = {};
        this._boxCache = {};
        this._root = null;
        this._outer = null!;
        this._inner = null!;
        this._content = null!;
        this._text = null!;
        this._box = null!;
    }

    /**
     * @param contentClasses Classes of the element inside the inner circle; empty when the visual has none.
     * @param innerInlineStyle The inner element's inline style, e.g. a patrol's border colour.
     * @param textClasses Classes of the text element inside the content; null when there is no text.
     */
    read(outerClasses: string, innerClasses: string, contentClasses: string = '', innerInlineStyle: string = '', textClasses: string | null = null): EnemyCanvasStyle {
        let key = `${outerClasses}|${innerClasses}|${contentClasses}|${innerInlineStyle}|${textClasses}`;
        if (this._cache.hasOwnProperty(key)) {
            return this._cache[key];
        }

        this._ensureProbeElements();

        this._outer.className = `outer ${outerClasses}`;
        this._inner.className = `inner ${innerClasses}`;
        this._inner.style.cssText = innerInlineStyle;
        this._content.className = contentClasses;
        this._text.className = textClasses ?? '';

        let outerStyle = window.getComputedStyle(this._outer);
        let innerStyle = window.getComputedStyle(this._inner);
        let contentStyle = window.getComputedStyle(this._content);
        let textStyle = textClasses === null ? null : window.getComputedStyle(this._text);

        let result = {
            outerBackgroundColor: EnemyCanvasStyleProbe.toCanvasColor(outerStyle.backgroundColor),
            innerBackgroundColor: EnemyCanvasStyleProbe.toCanvasColor(innerStyle.backgroundColor),
            innerImageUrl: EnemyCanvasStyleProbe.parseCssUrl(innerStyle.backgroundImage),
            innerImageFit: EnemyCanvasStyleProbe.toImageFit(innerStyle.backgroundSize),
            innerImageBlendMode: EnemyCanvasStyleProbe.toCompositeOperation(innerStyle.backgroundBlendMode),
            contentBackgroundColor: contentClasses === '' ?
                null : EnemyCanvasStyleProbe.toCanvasColor(contentStyle.backgroundColor),
            contentImageFit: EnemyCanvasStyleProbe.toImageFit(contentStyle.backgroundSize),
            contentImageBlendMode: EnemyCanvasStyleProbe.toCompositeOperation(contentStyle.backgroundBlendMode),
            innerBorderWidth: EnemyCanvasStyleProbe.toBorderWidth(innerStyle.borderTopWidth, innerStyle.borderTopStyle),
            innerBorderColor: EnemyCanvasStyleProbe.toCanvasColor(innerStyle.borderTopColor),
            innerBorderDashed: innerStyle.borderTopStyle === 'dashed' || innerStyle.borderTopStyle === 'dotted',
            textColor: textStyle === null ? null : EnemyCanvasStyleProbe.toCanvasColor(textStyle.color),
            textFontStyle: textStyle === null ? '' : textStyle.fontStyle,
            textFontWeight: textStyle === null ? '' : textStyle.fontWeight,
            textFontFamily: textStyle === null ? '' : textStyle.fontFamily,
            textGlyph: textStyle === null ? null :
                EnemyCanvasStyleProbe.parseCssContent(window.getComputedStyle(this._text, '::before').content),
        };

        this._cache[key] = result;

        return result;
    }

    /**
     * @param classes Every class of the box, e.g. 'modifier modifier_external truesight'.
     */
    readBox(classes: string): EnemyCanvasBoxStyle {
        if (this._boxCache.hasOwnProperty(classes)) {
            return this._boxCache[classes];
        }

        this._ensureProbeElements();

        this._box.className = classes;

        let style = window.getComputedStyle(this._box);
        let borderWidth = EnemyCanvasStyleProbe.toBorderWidth(style.borderTopWidth, style.borderTopStyle);
        let borderBoxGrowth = style.boxSizing === 'border-box' ? 0 : borderWidth * 2;
        let result = {
            width: (parseFloat(style.width) || 0) + borderBoxGrowth,
            height: (parseFloat(style.height) || 0) + borderBoxGrowth,
            backgroundColor: EnemyCanvasStyleProbe.toCanvasColor(style.backgroundColor),
            borderWidth: borderWidth,
            borderColor: EnemyCanvasStyleProbe.toCanvasColor(style.borderTopColor),
            borderDashed: style.borderTopStyle === 'dashed' || style.borderTopStyle === 'dotted',
            borderRadius: parseFloat(style.borderTopLeftRadius) || parseFloat(style.borderRadius) || 0,
            imageUrl: EnemyCanvasStyleProbe.parseCssUrl(style.backgroundImage),
            imagePosition: style.backgroundPosition || '0% 0%',
            imageSize: style.backgroundSize || 'auto',
        };

        this._boxCache[classes] = result;

        return result;
    }

    /**
     * @private
     */
    _ensureProbeElements() {
        if (this._root !== null) {
            return;
        }

        this._root = document.createElement('div');
        this._root.setAttribute('aria-hidden', 'true');
        this._root.style.cssText = 'position: absolute; left: -10000px; top: -10000px; visibility: hidden; pointer-events: none;';

        this._outer = document.createElement('div');
        this._inner = document.createElement('div');
        this._content = document.createElement('div');
        this._text = document.createElement('div');
        this._box = document.createElement('div');

        this._content.appendChild(this._text);
        this._inner.appendChild(this._content);
        this._outer.appendChild(this._inner);
        this._root.appendChild(this._outer);
        this._root.appendChild(this._box);

        (this._parentElement ?? document.body).appendChild(this._root);
    }

    /**
     * @param cssBackgroundImage A computed background-image value, e.g. url("https://.../melee.png").
     */
    static parseCssUrl(cssBackgroundImage: string): string | null {
        if (typeof cssBackgroundImage !== 'string') {
            return null;
        }

        let match = cssBackgroundImage.match(/url\(\s*(['"]?)(.*?)\1\s*\)/);

        return match === null || match[2] === '' ? null : match[2];
    }

    /**
     * @param size In CSS pixels.
     * @returns A CanvasRenderingContext2D font for the style's text at that size.
     */
    static toCanvasFont(style: EnemyCanvasStyle, size: number): string {
        return [style.textFontStyle, style.textFontWeight, `${size}px`, style.textFontFamily || 'sans-serif']
            .filter(part => part !== '')
            .join(' ');
    }

    /**
     * @param cssContent A computed ::before content value, e.g. '"\\f057"', 'none' or 'normal'.
     */
    static parseCssContent(cssContent: string): string | null {
        if (typeof cssContent !== 'string') {
            return null;
        }

        // Everything after the first string is alternative text, e.g. '"\\f057" / ""'
        let match = cssContent.match(/^(['"])((?:\\.|(?!\1).)+)\1/);

        return match === null ? null : match[2];
    }

    /**
     * @param cssWidth A computed border width, e.g. '3px'.
     * @param cssStyle A computed border style; 'none' and 'hidden' draw no border at any width.
     */
    static toBorderWidth(cssWidth: string, cssStyle: string): number {
        if (cssStyle === 'none' || cssStyle === 'hidden') {
            return 0;
        }

        return parseFloat(cssWidth) || 0;
    }

    /**
     * @param cssColor A computed colour, e.g. rgb(220, 60, 60) or rgba(0, 0, 0, 0).
     * @returns The colour, or null when it is fully transparent (nothing to fill).
     */
    static toCanvasColor(cssColor: string): string | null {
        if (typeof cssColor !== 'string' || cssColor === '' || cssColor === 'transparent') {
            return null;
        }

        let match = cssColor.replace(/\s+/g, '').match(/^rgba\(\d+,\d+,\d+,([\d.]+)\)$/);
        if (match !== null && parseFloat(match[1]) === 0) {
            return null;
        }

        return cssColor;
    }

    /**
     * @returns 'contain' or 'cover'.
     */
    static toImageFit(cssBackgroundSize: string): string {
        return cssBackgroundSize === 'contain' ? 'contain' : 'cover';
    }

    /**
     * CSS blend modes and canvas composite operations share their names, except CSS's 'normal'.
     */
    static toCompositeOperation(cssBlendMode: string): string {
        if (typeof cssBlendMode !== 'string' || cssBlendMode === '' || cssBlendMode === 'normal') {
            return 'source-over';
        }

        // Several background layers produce a comma separated list; the image is the first layer
        return cssBlendMode.split(',')[0].trim();
    }
}
