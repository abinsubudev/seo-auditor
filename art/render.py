"""Draws the pictures in public/ice from the shaders in this folder.

pip install playwright pillow
python art/render.py
"""
import base64
import io
from pathlib import Path

from PIL import Image
from playwright.sync_api import sync_playwright

HERE = Path(__file__).parent
OUT = HERE.parent / "public" / "ice"
PICTURES = {"iceberg": (1520, 1240), "sky": (2560, 330), "sea": (2560, 890)}
SMOOTH = 2  # rays across one pixel

# The picture is drawn in small squares, so a slow graphics card is not kept busy for too long
DRAW = """async ([source, width, height]) => {
    const size = 128;
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = size;
    const gl = canvas.getContext('webgl2', { alpha: true, premultipliedAlpha: false, preserveDrawingBuffer: true });
    const program = gl.createProgram();
    for (const [type, text] of [[gl.VERTEX_SHADER, '#version 300 es\\nin vec2 a; void main() { gl_Position = vec4(a, 0, 1); }'], [gl.FRAGMENT_SHADER, source]]) {
        const shader = gl.createShader(type);
        gl.shaderSource(shader, text);
        gl.compileShader(shader);
        if (!gl.getShaderParameter(shader, gl.COMPILE_STATUS)) throw new Error(gl.getShaderInfoLog(shader));
        gl.attachShader(program, shader);
    }
    gl.linkProgram(program);
    gl.useProgram(program);
    gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer());
    gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW);
    gl.enableVertexAttribArray(0);
    gl.vertexAttribPointer(0, 2, gl.FLOAT, false, 0, 0);
    gl.viewport(0, 0, size, size);
    gl.uniform2f(gl.getUniformLocation(program, 'uRes'), width, height);
    const picture = Object.assign(document.createElement('canvas'), { width, height });
    const context = picture.getContext('2d');
    const pixels = new Uint8Array(size * size * 4);
    for (let y = 0; y < height; y += size) for (let x = 0; x < width; x += size) {
        gl.uniform2f(gl.getUniformLocation(program, 'uOff'), x, y);
        gl.drawArrays(gl.TRIANGLES, 0, 3);
        gl.readPixels(0, 0, size, size, gl.RGBA, gl.UNSIGNED_BYTE, pixels);
        const square = new ImageData(size, size);
        for (let row = 0; row < size; row++) square.data.set(pixels.subarray(row * size * 4, (row + 1) * size * 4), (size - 1 - row) * size * 4);
        context.putImageData(square, x, height - y - size);
        await new Promise((next) => setTimeout(next));
    }
    return picture.toDataURL('image/png');
}"""

with sync_playwright() as play:
    page = play.chromium.launch(channel="chrome").new_page()
    for name, (width, height) in PICTURES.items():
        source = (HERE / f"{name}.frag").read_text().replace("#version 300 es", f"#version 300 es\n#define AA {SMOOTH}")
        data = page.evaluate(DRAW, [source, width, height])
        picture = Image.open(io.BytesIO(base64.b64decode(data.split(",")[1])))
        if name != "iceberg":
            picture = picture.convert("RGB")
        picture.save(OUT / f"{name}.webp", quality=87, method=6)
        print(name, picture.size)
