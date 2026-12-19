import { execFile } from 'node:child_process'
import { existsSync } from 'node:fs'
import { readFile, writeFile, mkdir } from 'node:fs/promises'
import { join, resolve } from 'node:path'

/**
 * 将 CDP 录屏帧编码为 mp4。
 */

const root = resolve(import.meta.dirname, '..')
const dir = join(root, '圈子功能测试录屏')
const framesDir = join(dir, 'frames')
const manifest = JSON.parse(await readFile(join(framesDir, 'manifest.json'), 'utf8'))
if (!manifest.length) throw new Error('没有录屏帧可编码。')

const ffmpeg = [
  process.env.FFMPEG_PATH,
  join(root, '.local-tools', 'ffmpeg.exe'),
].filter(Boolean).find(path => existsSync(path)) || 'ffmpeg'

const lines = []
manifest.forEach((frame, index) => {
  const next = manifest[index + 1]
  const duration = next ? Math.max(0.05, (next.t - frame.t) / 1000) : 0.8
  lines.push(`file '${join(framesDir, frame.file).replaceAll('\\', '/')}'`)
  lines.push(`duration ${duration.toFixed(3)}`)
})
lines.push(`file '${join(framesDir, manifest.at(-1).file).replaceAll('\\', '/')}'`)

await mkdir(dir, { recursive: true })
const listPath = join(framesDir, 'concat.txt')
await writeFile(listPath, lines.join('\n'))

const output = join(dir, '圈子功能本地联调录屏.mp4')
await new Promise((resolvePromise, reject) => {
  execFile(ffmpeg, [
    '-y',
    '-f', 'concat',
    '-safe', '0',
    '-i', listPath,
    '-vf', 'scale=780:1688:force_original_aspect_ratio=decrease,pad=780:1688:(ow-iw)/2:(oh-ih)/2:color=white,format=yuv420p',
    '-vsync', 'vfr',
    '-c:v', 'libx264',
    '-preset', 'veryfast',
    '-crf', '22',
    '-movflags', '+faststart',
    output,
  ], { maxBuffer: 64 * 1024 * 1024 }, (error, stdout, stderr) => {
    if (error) reject(new Error(`${error.message}\n${stderr?.slice(-2000)}`))
    else resolvePromise()
  })
})

console.log(`已生成 ${output}`)
