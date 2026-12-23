// "#ff66aa" or "#f6a" to [hue 0-360, saturation 0-100, lightness 0-100]
export function hexToHSL(hex) {
    let full = hex;
    if (hex.length === 4) {
        full = "#" + hex[1] + hex[1] + hex[2] + hex[2] + hex[3] + hex[3];
    }
    const r = parseInt(full.slice(1, 3), 16);
    const g = parseInt(full.slice(3, 5), 16);
    const b = parseInt(full.slice(5, 7), 16);

    const [h, s, l] = rgbToHsl(r, g, b);
    return [Math.round(h * 360), +(s * 100).toFixed(1), +(l * 100).toFixed(1)];
}

// all three come back as 0-1
export function rgbToHsl(r, g, b) {
    r /= 255;
    g /= 255;
    b /= 255;

    const max = Math.max(r, g, b);
    const min = Math.min(r, g, b);
    const l = (max + min) / 2;
    if (max === min) {
        return [0, 0, l];
    }

    const d = max - min;
    let s = d / (max + min);
    if (l > 0.5) {
        s = d / (2 - max - min);
    }

    let h = (r - g) / d + 4;
    if (max === r) {
        h = (g - b) / d;
        if (g < b) {
            h += 6;
        }
    } else if (max === g) {
        h = (b - r) / d + 2;
    }
    return [h / 6, s, l];
}

// blue when it can't be read, like an image from another domain
export function getAverageRGB(image) {
    const fallback = { r: 0, g: 0, b: 255 };
    const canvas = document.createElement("canvas");
    const context = canvas.getContext("2d");
    if (context === null) {
        return fallback;
    }

    canvas.width = image.naturalWidth || image.offsetWidth || image.width;
    canvas.height = image.naturalHeight || image.offsetHeight || image.height;

    let pixels;
    try {
        context.drawImage(image, 0, 0);
        pixels = context.getImageData(0, 0, canvas.width, canvas.height).data;
    } catch (e) {
        return fallback;
    }

    // every 5th pixel is close enough
    const rgb = { r: 0, g: 0, b: 0 };
    let count = 0;
    for (let i = 0; i < pixels.length; i += 5 * 4) {
        count++;
        rgb.r += pixels[i];
        rgb.g += pixels[i + 1];
        rgb.b += pixels[i + 2];
    }
    rgb.r = Math.floor(rgb.r / count);
    rgb.g = Math.floor(rgb.g / count);
    rgb.b = Math.floor(rgb.b / count);
    return rgb;
}
