#!/usr/bin/env python3
"""
App icon aur splash PNG files banata hai (Android + iOS).

PNG binary files Git mein nahi rakhi jatein, is liye repo clone karne ke
baad, Android Studio / Xcode mein build karne se pehle ye script ek dafa
chalana lazmi hai:

    pip install Pillow
    python3 scripts/generate-app-icons.py
    # ya: npm run app:icons

Design maujooda placeholder logo (resources/icon.svg) jaisa hai:
teal #0e9aa7 background, safed medical cross, orange pulse line.
Asal logo aane par resources/icon.svg badlein aur ye script dobara
chalain, ya apni PNG files inhi jagahon par rakh dein.
"""

from pathlib import Path

from PIL import Image, ImageDraw

FRONTEND = Path(__file__).resolve().parent.parent
TEAL = (14, 154, 167, 255)        # #0e9aa7
TEAL_DARK = (10, 110, 120, 255)   # #0a6e78
WHITE = (255, 255, 255, 255)
ACCENT = (244, 162, 97, 255)      # #f4a261
TRANSPARENT = (0, 0, 0, 0)


def draw_logo(draw: ImageDraw.ImageDraw, box, background=True):
    """64x64 walay logo design ko diye gaye box mein scale karke banao."""
    x0, y0, x1, y1 = box
    s = (x1 - x0) / 64.0

    def px(v):
        return x0 + v * s

    def py(v):
        return y0 + v * s

    if background:
        draw.rounded_rectangle([px(2), py(2), px(62), py(62)],
                               radius=16 * s, fill=TEAL)
    # Safed medical cross
    draw.polygon([
        (px(26), py(14)), (px(38), py(14)), (px(38), py(26)),
        (px(50), py(26)), (px(50), py(38)), (px(38), py(38)),
        (px(38), py(50)), (px(26), py(50)), (px(26), py(38)),
        (px(14), py(38)), (px(14), py(26)), (px(26), py(26)),
    ], fill=WHITE)
    # Orange pulse line
    draw.line([
        (px(10), py(50)), (px(22), py(50)), (px(26), py(43)),
        (px(32), py(55)), (px(36), py(50)), (px(54), py(50)),
    ], fill=ACCENT, width=max(1, round(4 * s)), joint="curve")


def icon_image(size: int, round_icon: bool = False) -> Image.Image:
    """Supersampling se saaf kinare."""
    scale = 4
    img = Image.new("RGBA", (size * scale, size * scale), TRANSPARENT)
    draw = ImageDraw.Draw(img)
    if round_icon:
        draw.ellipse([0, 0, size * scale, size * scale], fill=TEAL)
        pad = size * scale * 0.14
        draw_logo(draw, (pad, pad, size * scale - pad, size * scale - pad),
                  background=False)
    else:
        draw_logo(draw, (0, 0, size * scale, size * scale))
    return img.resize((size, size), Image.LANCZOS)


def foreground_image(size: int) -> Image.Image:
    """Adaptive icon foreground: transparent, logo darmiyan ke mehfooz hissay mein."""
    scale = 4
    img = Image.new("RGBA", (size * scale, size * scale), TRANSPARENT)
    draw = ImageDraw.Draw(img)
    pad = size * scale * 0.20
    draw_logo(draw, (pad, pad, size * scale - pad, size * scale - pad))
    return img.resize((size, size), Image.LANCZOS)


def splash_image(width: int, height: int) -> Image.Image:
    img = Image.new("RGBA", (width, height), TEAL)
    draw = ImageDraw.Draw(img)
    logo = round(min(width, height) * 0.36)
    x0 = (width - logo) // 2
    y0 = (height - logo) // 2
    # Splash par gehra teal wala rounded box taake logo numayan ho.
    scale = 4
    big = Image.new("RGBA", (logo * scale, logo * scale), TRANSPARENT)
    big_draw = ImageDraw.Draw(big)
    big_draw.rounded_rectangle([0, 0, logo * scale, logo * scale],
                               radius=round(logo * scale * 0.25), fill=TEAL_DARK)
    draw_logo(big_draw, (0, 0, logo * scale, logo * scale), background=False)
    img.alpha_composite(big.resize((logo, logo), Image.LANCZOS), (x0, y0))
    return img


def save(img: Image.Image, path: Path):
    path.parent.mkdir(parents=True, exist_ok=True)
    img.save(path, "PNG")
    print(f"  {path.relative_to(FRONTEND)}  {img.width}x{img.height}")


def main():
    print("Android icons:")
    densities = {
        "mdpi": (48, 108), "hdpi": (72, 162), "xhdpi": (96, 216),
        "xxhdpi": (144, 324), "xxxhdpi": (192, 432),
    }
    res = FRONTEND / "android/app/src/main/res"
    for name, (icon_size, fg_size) in densities.items():
        folder = res / f"mipmap-{name}"
        save(icon_image(icon_size), folder / "ic_launcher.png")
        save(icon_image(icon_size, round_icon=True), folder / "ic_launcher_round.png")
        save(foreground_image(fg_size), folder / "ic_launcher_foreground.png")

    print("Android splash:")
    splashes = {
        "drawable": (480, 320),
        "drawable-land-mdpi": (480, 320), "drawable-port-mdpi": (320, 480),
        "drawable-land-hdpi": (800, 480), "drawable-port-hdpi": (480, 800),
        "drawable-land-xhdpi": (1280, 720), "drawable-port-xhdpi": (720, 1280),
        "drawable-land-xxhdpi": (1600, 960), "drawable-port-xxhdpi": (960, 1600),
        "drawable-land-xxxhdpi": (1920, 1280), "drawable-port-xxxhdpi": (1280, 1920),
    }
    for folder_name, (w, h) in splashes.items():
        save(splash_image(w, h), res / folder_name / "splash.png")

    print("iOS icon aur splash:")
    assets = FRONTEND / "ios/App/App/Assets.xcassets"
    # App Store icon mein transparency nahi hoti, background teal rakho.
    ios_icon = Image.new("RGBA", (1024, 1024), TEAL)
    ios_icon.alpha_composite(icon_image(1024))
    save(ios_icon.convert("RGB"), assets / "AppIcon.appiconset/AppIcon-512@2x.png")
    for filename in ("splash-2732x2732.png", "splash-2732x2732-1.png",
                     "splash-2732x2732-2.png"):
        save(splash_image(2732, 2732).convert("RGB"),
             assets / "Splash.imageset" / filename)

    print("Ho gaya. Ab npx cap sync karke Android Studio / Xcode mein build karein.")


if __name__ == "__main__":
    main()
