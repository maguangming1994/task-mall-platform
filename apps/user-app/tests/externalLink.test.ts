import { describe, expect, it } from 'vitest'
import { externalLinkHost, safeHttpUrl, splitContentByUrl } from '../src/utils/externalLink'

describe('splitContentByUrl', () => {
  it('拆分 HTTP/HTTPS 链接并将句末标点留在正文', () => {
    expect(splitContentByUrl('来看 https://example.com/a?x=1，再看 http://localhost:8080/video.mp4。')).toEqual([
      { type: 'text', value: '来看 ' },
      { type: 'url', value: 'https://example.com/a?x=1' },
      { type: 'text', value: '，再看 ' },
      { type: 'url', value: 'http://localhost:8080/video.mp4' },
      { type: 'text', value: '。' },
    ])
  })

  it('保留无链接正文、换行和链接后的文字', () => {
    expect(splitContentByUrl('第一行\n第二行没有链接')).toEqual([
      { type: 'text', value: '第一行\n第二行没有链接' },
    ])
    expect(splitContentByUrl('HTTPS://EXAMPLE.COM/A 后面的文字')).toEqual([
      { type: 'url', value: 'HTTPS://EXAMPLE.COM/A' },
      { type: 'text', value: ' 后面的文字' },
    ])
  })

  it('不识别其他协议、协议相对地址和裸域名', () => {
    for (const content of [
      'javascript:alert(1)',
      'data:text/html,hello',
      'file:///tmp/video.mp4',
      'ftp://example.com/video.mp4',
      '//example.com/video.mp4',
      'www.example.com/video.mp4',
    ]) {
      expect(splitContentByUrl(content)).toEqual([{ type: 'text', value: content }])
    }
  })
})

describe('safeHttpUrl', () => {
  it('仅允许带有效主机信息的 HTTP/HTTPS 地址', () => {
    expect(safeHttpUrl('  https://example.com/video.mp4?x=1#part  ')).toBe('https://example.com/video.mp4?x=1#part')
    expect(safeHttpUrl('http://127.0.0.1:8080/video.mp4')).toBe('http://127.0.0.1:8080/video.mp4')
    expect(externalLinkHost('https://example.com:8443/a')).toBe('example.com:8443')
  })

  it('拒绝危险协议、缺失主机、空白和凭据伪装地址', () => {
    for (const value of [
      'javascript:alert(1)',
      'data:text/html,hello',
      'https://',
      'https:///path',
      'https://exa mple.com',
      'https://user@example.com@evil.com/a',
      '',
      null,
      undefined,
    ]) {
      expect(safeHttpUrl(value)).toBe('')
    }
  })
})
