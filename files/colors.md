---
title: Colors
---

# Colors

The colors are parsed and validated, minified, converted between the color spaces, and lowered for the browsers that do
not support them. The functions of the library compute the distance between two colors and convert a color token.

## Supported colors

| Syntax | Examples | Output |
|--------|----------|--------|
| the 148 named colors, `transparent` | `red`, `rebeccapurple`, `transparent` | minified: `transparent` is `#0000` |
| hexadecimal | `#f00`, `#ff000080` | minified |
| `rgb()`, `rgba()`, `hsl()`, `hsla()`, `hwb()` | `rgb(255 0 0 / 50%)`, `rgba(0,0,255,.5)`, `hsl(120deg 100% 50%)` | computed |
| `lab()`, `lch()`, `oklab()`, `oklch()` | `oklch(70% .1 200)` | computed |
| `color()` | `color(display-p3 1 .5 0)` | computed |
| `device-cmyk()` | `device-cmyk(0 .5 1 0)` | computed |
| relative colors, `alpha()` | `lab(from #123456 calc(l + 10) a b)`, `alpha(from red / .5)` | computed |
| `color-mix()` | `color-mix(in lch longer hue, hsl(200deg 50% 80%), coral)` | computed |
| `light-dark()` | `light-dark(red, #f00)` | the first color when both colors are the same |
| HDR colors | `jzazbz()`, `jzczhz()`, `ictcp()`, `color(rec2100-pq …)` | converted to `xyz-d65` only, see [HDR colors](#hdr-colors) |
| `currentcolor`, system colors | `currentcolor`, `Canvas` | kept |
| `contrast-color()`, `color-hdr()`, `color-layers()` | `contrast-color(red)` | validated, kept |

The color spaces of `color()`: `srgb`, `srgb-linear`, `display-p3`, `display-p3-linear`, `a98-rgb`, `prophoto-rgb`,
`rec2020`, `xyz`, `xyz-d50`, `xyz-d65`, and the HDR color spaces `rec2100-pq`, `rec2100-hlg` and `rec2100-linear`.
`color-mix()` interpolates in these color spaces (except the HDR color spaces), in `lab` and `oklab`, and in the polar
color spaces `hsl`, `hwb`, `lch` and `oklch` with a hue interpolation method (`shorter hue`, `longer hue`,
`increasing hue`, `decreasing hue`).

## Parsing

A color is parsed as a color token: `$arena->getColorType()` returns its color type (a `ColorType` constant),
`$arena->tokens()` its arguments.

```php
use TBela\CSS\{ColorType, EnumToken};
use function TBela\CSS\parseString;

['arena' => $arena, 'tokens' => [$color]] = parseString(null, 'oklch(70% .1 200)');

echo array_search($arena->getType($color), (new ReflectionClass(EnumToken::class))->getConstants(), true), "\n";
echo array_search($arena->getColorType($color), (new ReflectionClass(ColorType::class))->getConstants(), true), "\n";
```

Output:

```text
ColorTokenType
OKLCH
```

A color that is not valid is reported in the errors of the result. The declaration that contains it is kept as it is
written by default, and dropped with `'lenient' => false`.

```php
use function TBela\CSS\parse;

$result = parse('a { color: rgb(300 0 0 / 2 3); background: red }');

foreach ($result->errors as $error) {
    echo $error['message'], ' (', $error['action'], ")\n";
}
```

Output:

```text
invalid number of arguments in rgb() (drop)
```

## Conversion

The colors are converted with the option `convertColor`. By default the colors are rendered in their shortest form:
a named color, a hexadecimal color, or the original color when it cannot be converted without losing information.
`'convertColor' => false` keeps the colors as they are written. A color type converts the colors to that color space:

- `ColorType::HEX`
- `ColorType::RGB` or `ColorType::RGBA`
- `ColorType::HSL` or `ColorType::HSLA`
- `ColorType::HWB`
- `ColorType::CMYK` or `ColorType::DEVICE_CMYK`
- `ColorType::SRGB`
- `ColorType::SRGB_LINEAR`
- `ColorType::DISPLAY_P3`
- `ColorType::DISPLAY_P3_LINEAR`
- `ColorType::PROPHOTO_RGB`
- `ColorType::A98_RGB`
- `ColorType::REC2020`
- `ColorType::XYZ` or `ColorType::XYZ_D65`
- `ColorType::XYZ_D50`
- `ColorType::LAB`
- `ColorType::LCH`
- `ColorType::OKLAB`
- `ColorType::OKLCH`
- `ColorType::REC2100_PQ` (HDR)
- `ColorType::REC2100_HLG` (HDR)
- `ColorType::REC2100_LINEAR` (HDR)
- `ColorType::JZAZBZ` (HDR)
- `ColorType::JZCZHZ` (HDR)
- `ColorType::ICTCP` (HDR)

The HDR colors, and the `color-mix()` that mixes them in an xyz color space, are converted to `ColorType::XYZ_D65` and
to the HDR color spaces only: the other color spaces would clamp the values, the HDR colors are kept as they are. See
[HDR colors](#hdr-colors) to insert a converted copy instead.

```php
use TBela\CSS\ColorType;
use function TBela\CSS\transform;

$css = <<<'CSS'
.color-map {
    color: lab(from #123456 calc(l + 10) a b);
    background-color: lab(from hsl(180 100% 50%) calc(l - 10) a b);
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'convertColor' => ColorType::RGB,
]);

echo $result->code;
```

Output:

```css
.color-map {
 color: rgb(45 74 111);
 background-color: rgb(0 226 226)
}
```

## Minification

The colors are minified: the color functions, the relative colors and `color-mix()` are computed, and the color is
rendered in its shortest form.

```php
use function TBela\CSS\transform;

$css = <<<'CSS'
.color1 {
    --color1: color(from green srgb r g b / 0.5);
    --color2: color(from #123456 xyz calc(x + 0.75) y calc(z - 0.35));
    --color3: color(display-p3 1 0.5 0);
    --color4: color(display-p3 1 0.5 0 / .5);
    --color5: color-mix(in lab, plum 60%, #123456 50%);
    --color6: color-mix(in lch longer hue, hsl(200deg 50% 80%), coral);
}
CSS;

echo transform($css, ['beautify' => true])->code;
```

Output:

```css
.color1 {
 --color1: #00800080;
 --color2: red;
 --color3: #ff7600;
 --color4: #ff760080;
 --color5: #816d9d;
 --color6: #88ca86
}
```

`light-dark()` whose colors are the same is its first color:

```php
use function TBela\CSS\transform;

$result = transform('a { color: light-dark(rgb(255 0 0), hsl(0 100% 50%)); background: light-dark(red, blue) }', [
    'beautify' => true,
]);

echo $result->code;
```

Output:

```css
a {
 color: red;
 background: light-dark(red,blue)
}
```

A relative color that references a css variable is computed when the variables are inlined
(`Features::INLINE_CSS_VARIABLES`):

```php
use TBela\CSS\Features;
use function TBela\CSS\transform;

$css = <<<'CSS'
html { --bluegreen: oklab(54.3% -22.5% -5%); }
.overlay { background: oklab(from var(--bluegreen) calc(1.0 - l) calc(a * 0.8) b); }
CSS;

$result = transform($css, [
    'beautify' => true,
    'features' => Features::DEFAULT | Features::INLINE_CSS_VARIABLES,
]);

echo $result->code;
```

Output:

```css
.overlay {
 background: #0c6464
}
```

The channel keywords of a relative color (`r`, `g`, `b`, `h`, `s`, `l`, `c`, `alpha`, ...) are numbers: `h` is the hue of
the origin color in degrees, without its unit. A math function that mixes a channel keyword with an angle or a
percentage is not valid: the color is kept as it is written, and the error points to the token that is not valid.

```php
use TBela\CSS\Features;
use function TBela\CSS\transform;

$css = <<<'CSS'
html { --base: oklch(52.6% .115 44.6deg); }
.a { color: oklch(from var(--base) l c calc(h + 90)); }
.b { color: lch(from red l c min(h, 10deg)); }
CSS;

$result = transform($css, [
    'beautify' => true,
    'features' => Features::DEFAULT | Features::INLINE_CSS_VARIABLES,
]);

echo $result->code, PHP_EOL;
echo implode(PHP_EOL, array_column($result->errors, 'message'));
```

Output:

```text
.a {
 color: #4d792f
}
.b {
 color: lch(from red l c min(h,10deg))
}
incompatible types in math function in lch()
```

`lch(from red l c min(h, 10))` is valid.

## Syntax lowering

### HDR colors

The HDR colors (`jzazbz()`, `jzczhz()`, `ictcp()`, `color(rec2100-pq …)`, `color(rec2100-hlg …)`,
`color(rec2100-linear …)`) are not supported by the browsers yet: their conversion is opt-in, it is not part of
`Features::DEFAULT` nor of `Features::ALL`. With `Features::LOWER_HDR_COLORS`, a copy of each declaration that contains
an HDR color is rendered before it, with the HDR colors converted to `xyz-d65`: the browsers that do not support the HDR
colors use the copy, the others use the HDR color. The copy is not inserted in the ast: `render()` writes it when its
`features` include `Features::LOWER_HDR_COLORS`.

`xyz-d65` does not lose information: the values are not clamped, the colors brighter than the HDR reference white
(203 cd/m²) and out of the sRGB gamut are kept. The converted colors are rendered with 8 decimals, the precision
required by CSS Color HDR 1. The option `hdrColorType` converts them to another color space: the colors converted to
sRGB (hex, `rgb()`, `hsl()`, `hwb()`) are clamped.

The colors of the copy are not converted by the option `convertColor`.
A declaration whose HDR colors cannot be converted is not copied.

```php
use TBela\CSS\Features;
use function TBela\CSS\transform;

$css = <<<'CSS'
a {
    color: color(rec2100-pq .58 .58 .58);
    background: linear-gradient(jzczhz(.2 .1 30), red);
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'features' => Features::DEFAULT | Features::LOWER_HDR_COLORS,
]);

echo $result->code;
```

Output:

```css
a {
 color: color(xyz .9442113 .99342986 1.08190249);
 color: color(rec2100-pq .58 .58 .58);
 background: linear-gradient(color(xyz .92135697 .64897042 .44803775),red);
 background: linear-gradient(jzczhz(.2 .1 30),red)
}
```

With `'hdrColorType' => ColorType::DISPLAY_P3`, the copies use `display-p3`:

```php
use TBela\CSS\{ColorType, Features};
use function TBela\CSS\transform;

$result = transform('a { color: color(rec2100-pq .58 .58 .58) }', [
    'beautify' => true,
    'features' => Features::DEFAULT | Features::LOWER_HDR_COLORS,
    'hdrColorType' => ColorType::DISPLAY_P3,
]);

echo $result->code;
```

Output:

```css
a {
 color: color(display-p3 .99710632 .99710632 .99710632);
 color: color(rec2100-pq .58 .58 .58)
}
```

#### HDR colors in color-mix()

A `color-mix()` that mixes HDR colors is converted when it is interpolated in an xyz color space (`xyz`, `xyz-d65`,
`xyz-d50`): the colors are converted to xyz without losing information. The mixes interpolated in the other color
spaces are kept as they are.

```php
use TBela\CSS\Features;
use function TBela\CSS\transform;

$css = <<<'CSS'
a {
    color: color-mix(in xyz-d65, color(rec2100-pq .58 .58 .58) 40%, jzczhz(.2 .1 30));
    border-color: color-mix(in oklab, ictcp(.5 0 0), red);
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'features' => Features::DEFAULT | Features::LOWER_HDR_COLORS,
]);

echo $result->code;
```

Output:

```css
a {
 color: color(xyz .9304987 .7867542 .70158365);
 color: color-mix(in xyz,color(rec2100-pq .58 .58 .58) 40%,jzczhz(.2 .1 30));
 border-color: color-mix(in oklab,ictcp(.5 0 0),red)
}
```

#### HDR colors and convertColor

Without `Features::LOWER_HDR_COLORS`, the HDR colors are converted by the option `convertColor` when it is
`ColorType::XYZ_D65` or an HDR color space only, they are replaced instead of copied. The other color spaces would
clamp the values: the HDR colors are kept as they are.

```php
use TBela\CSS\ColorType;
use function TBela\CSS\transform;

$css = <<<'CSS'
a {
    color: color-mix(in xyz-d65, color(rec2100-pq .58 .58 .58) 40%, jzczhz(.2 .1 30));
    background: jzazbz(.2 .01 -.02);
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'convertColor' => ColorType::XYZ_D65,
]);

echo $result->code;
```

Output:

```css
a {
 color: color(xyz .9304987 .7867542 .70158365);
 background: color(xyz .75816594 .74222483 .99478721)
}
```

### CSS color-mix() syntax

The `color-mix()` without a color space, a syntax of CSS Color 5, is computed:

```php
use TBela\CSS\ColorType;
use function TBela\CSS\transform;

$css = <<<'CSS'
table.colortable {
    color: color-mix(firebrick, goldenrod);
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'convertColor' => ColorType::SRGB,
]);

echo $result->code;
```

Output:

```css
table.colortable {
 color: color(srgb .787974 .417033 .141376)
}
```

## Utility functions

`convertColor()` converts a color token to another color space. Four functions compare two colors:
`okLabDistance()` and `isOkLabClose()` in the oklab color space, `hdr1ColorDistance()` and `isHDR1ColorClose()` with
the deltaE ITP of CSS Color HDR 1. See [Choosing a distance](#choosing-a-distance).

```php
use TBela\CSS\ColorType;
use function TBela\CSS\{convertColor, parseString, renderValue};

// the tokens are allocated in an arena
['arena' => $arena, 'tokens' => [$color]] = parseString(null, 'color-mix(red, green)');

// the arguments of the color function
$components = $arena->tokens($color);
// do something with the color components ...

// convert to the srgb color space. the converted color is a new token allocated in the arena
$srgbColor = convertColor($arena, $color, ColorType::SRGB);

// render the token
echo renderValue($arena, $srgbColor, ['convertColor' => false]);
```

Output:

```text
color(srgb .651595 .41238 .000819)
```

### Oklab distance

`okLabDistance($arena, $color1, $color2)` converts both colors to [oklab](https://www.w3.org/TR/css-color-4/#ok-lab)
and returns the euclidean distance of their L, a and b values and of their alpha
([deltaEOK](https://drafts.csswg.org/css-color-4/#color-difference-OK)). Oklab is a perceptual color space for the SDR
colors: the distance is 0 for the same color, about 0.02 for a just noticeable difference, 1 between white and black.

`isOkLabClose($arena, $color1, $color2, $threshold = 1e-5)` tells if each of the L, a and b values and the alpha (an
omitted alpha is 1) differ by at most `$threshold`. The default threshold is the standardized oklab ε of
[CSS Color 4](https://www.w3.org/TR/css-color-4/#comparing-color-values): two colors are equal when, converted to
oklab, all their components, including the alpha, compare as equal using an ε of 0.00001. It tells if two colors are
the same color written in two ways (`red`, `#f00`, `color(srgb 1 0 0)`). The minifier uses it to remove the duplicate
color stops of the gradients. Pass a threshold of about `0.02` to tell if two colors look the same.

The alpha is part of both: `red` and `#ff000080` are 0.5 apart, and not close.

```php
use function TBela\CSS\{isOkLabClose, okLabDistance, parseString};

// the whitespace tokens are skipped
['arena' => $arena, 'tokens' => [$orange, , $other, , $red, , $translucent]] = parseString(null, '#ff8000 #ff8001 red #ff000080');

printf("%.5f\n", okLabDistance($arena, $orange, $other));
var_dump(isOkLabClose($arena, $orange, $other));       // not the same color
var_dump(isOkLabClose($arena, $orange, $other, 0.02)); // they look the same

printf("%.1f\n", okLabDistance($arena, $red, $translucent));
var_dump(isOkLabClose($arena, $red, $translucent));    // the alpha differs
```

Output:

```text
0.00018
bool(false)
bool(true)
0.5
bool(false)
```

The HDR colors (`ictcp()`, `jzazbz()`, `jzczhz()`, `color(rec2100-pq …)`, `color(rec2100-hlg …)`,
`color(rec2100-linear …)`) are not converted to oklab: their values would be clamped. `okLabDistance()` returns `null`
and `isOkLabClose()` `false` when a color is an HDR color.

### HDR color distance

`hdr1ColorDistance($arena, $color1, $color2)` returns the deltaE ITP (ΔE<sub>ITP</sub>,
[ITU-R BT.2124](https://www.itu.int/rec/R-REC-BT.2124), [CSS Color HDR 1](https://drafts.csswg.org/css-color-hdr-1/#deltaEITP))
of two colors: the colors are converted to ICtCp without rounding, and the distance is
`720 × √(ΔI² + ΔT² + ΔP²)`, where T is half of Ct and P is Cp. ICtCp is a perceptual color space of absolute
luminance (up to 10000 cd/m²): a distance of 1 is a just noticeable difference, at any luminance. The colors are
converted from any color space: the HDR colors and the SDR colors.

The alpha is part of the distance, like in `okLabDistance()`: when a color has an alpha, the difference of the alphas
(an omitted alpha is 1) is added under the square root, `720 × √(ΔI² + ΔT² + ΔP² + Δα²)`. The alpha is not part of
ITU-R BT.2124: two opaque colors keep the deltaE ITP of the recommendation, and two colors whose alpha differs by 0.5
are 360 apart. A difference of alpha is always visible: `isHDR1ColorClose()` is `false` when the alphas differ by more
than 1/720.

`isHDR1ColorClose($arena, $color1, $color2, $threshold = 1)` tells if the distance is at most `$threshold`. The default
threshold, 1, is the just noticeable difference of the metric:
[Recommendation ITU-R BT.2124-0](https://www.itu.int/rec/R-REC-BT.2124-0-201901-I) (Objective metric for the
assessment of the potential visibility of colour differences in television, Annex 1) scales ΔE<sub>ITP</sub> by 720 so
that a distance of 1 is a just noticeable difference, and
[CSS Color HDR 1](https://drafts.csswg.org/css-color-hdr-1/#deltaEITP) uses the same formula. Two colors whose distance
is at most 1 cannot be told apart. A larger threshold accepts visible differences: a fallback color that is close
enough to the HDR color, for example.

```php
use function TBela\CSS\{hdr1ColorDistance, isHDR1ColorClose, parseString};

['arena' => $arena, 'tokens' => [$pq, , $ictcp, , $red]] = parseString(null, 'color(rec2100-pq .58 0 0) ictcp(44.6% -.129 .399) red');

printf("%.6f\n", hdr1ColorDistance($arena, $pq, $ictcp));
var_dump(isHDR1ColorClose($arena, $pq, $ictcp));      // the difference cannot be seen
var_dump(isHDR1ColorClose($arena, $pq, $ictcp, 0.1));

// an HDR color and an SDR color
printf("%.6f\n", hdr1ColorDistance($arena, $pq, $red));

// the alpha. the tokens are allocated in the same arena
['tokens' => [$translucent, , $other]] = parseString($arena, '#ff000080 rgb(255 0 0 / 50%)');

echo hdr1ColorDistance($arena, $red, $translucent), "\n"; // the alpha differs by 0.5
echo hdr1ColorDistance($arena, $translucent, $other), "\n"; // the same color and the same alpha
```

Output:

```text
0.353896
bool(true)
bool(false)
87.735015
360
0
```

### Choosing a distance

|                            | `okLabDistance()`, `isOkLabClose()`               | `hdr1ColorDistance()`, `isHDR1ColorClose()`          |
|----------------------------|---------------------------------------------------|------------------------------------------------------|
| color space                | oklab, relative to the SDR white                  | ICtCp, absolute luminance (cd/m²)                    |
| HDR colors                 | not compared: `null` / `false`                    | compared                                             |
| SDR colors                 | compared                                          | compared, with the SDR white at 203 cd/m²            |
| alpha                      | part of both                                      | part of both (not part of BT.2124)                   |
| just noticeable difference | about 0.02                                        | 1                                                    |
| default threshold          | 1e-5 per component (CSS Color 4): the same color  | 1 (ITU-R BT.2124): no visible difference             |

- Use `okLabDistance()` and `isOkLabClose()` for SDR colors: the colors of `rgb()`, `hsl()`, `hwb()`, `lab()`,
  `oklch()`, `color()` in an SDR color space, and the named colors. Oklab is the color space of the color interpolation
  and of the gamut mapping of CSS Color 4: its distance is the one browsers use. It is the fit to tell if two colors
  are the same color (the default threshold, the color comparison of CSS Color 4), or to measure a difference on a
  scale from 0 to 1.
- Use `hdr1ColorDistance()` and `isHDR1ColorClose()` when a color is an HDR color, or when the colors are compared by
  their absolute luminance: ICtCp is uniform from the dark colors to the HDR highlights, where oklab is defined for the
  SDR range only. It is the fit to tell if a difference can be seen (the default threshold is one just noticeable
  difference), and to compare an HDR color with its SDR fallback (see [HDR colors](#hdr-colors)).
