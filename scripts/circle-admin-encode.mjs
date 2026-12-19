import { execFile } from 'node:child_process'
import { existsSync } from 'node:fs'
import { readFile, writeFile } from 'node:fs/promises'
import { join, resolve } from 'node:path'

/**
 * 将后台圈子管理录屏帧编码为 1440×900 mp4。
 */

const root = resolve(import.meta.dirname, '..')
const dir = join(root, '圈子后台管理录屏')
const framesDir = join(dir, 'frames')
const manifest = JSON.parse(await readFile(join(framesDir, 'manifest.json'), 'utf8'))
if (!manifest.length) throw new Error('没有录屏帧可编码。')

const ffmpeg = [
  process.env.FFMPEG_PATH,
  'C:\\Users\\Administrator\\AppData\\Local\\Microsoft\\WinGet\\Packages\\Gyan.FFmpeg_Microsoft.Winget.Source_8wekyb3d8bbwe\\ffmpeg-9.1-full_build\\bin\\ffmpeg.exe',
].filter(Boolean).find(path => existsSync(path)) || 'ffmpeg'

const lines = []
manifest.forEach((frame, index) => {
  const next = manifest[index + 1]
  const duration = next ? Math.max(0.05, (next.t - frame.t) / 1000) : 0.8
  lines.push(`file '${join(framesDir, frame.file).replaceAll('\\', '/')}'`)
  lines.push(`duration ${duration.toFixed(3)}`)
})
lines.push(`file '${join(framesDir, manifest.at(-1).file).replaceAll('\\', '/')}'`)

const listPath = join(framesDir, 'concat.txt')
await writeFile(listPath, lines.join('\n'))

const output = join(dir, '圈子后台管理录屏.mp4')
await new Promise((resolvePromise, reject) => {
  execFile(ffmpeg, [
    '-y',
    '-f', 'concat',
    '-safe', '0',
    '-i', listPath,
    '-vf', 'scale=1440:900:force_original_aspect_ratio=decrease,pad=1440:900:(ow-iw)/2:(oh-ih)/2:color=white,format=yuv420p',
    '-fps_mode', 'vfr',
    '-c:v', 'libx264',
    '-preset', 'veryfast',
    '-crf', '21',
    '-movflags', '+faststart',
    output,
  ], { maxBuffer: 64 * 1024 * 1024 }, (error, stdout, stderr) => {
    if (error) reject(new Error(`${error.message}\n${stderr?.slice(-2000)}`))
    else resolvePromise()
  })
})

console.log(`已生成 ${output}`)
