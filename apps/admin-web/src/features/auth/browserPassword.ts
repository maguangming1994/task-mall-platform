type PasswordCredentialData = { id: string; password: string; name?: string }
type PasswordCredentialConstructor = new (data: PasswordCredentialData) => Credential

/**
 * 请求浏览器密码管理器保存/更新账号密码。
 * 密码只写入浏览器凭据库，不会进入 localStorage 或后端。
 * 浏览器不支持或用户取消时静默忽略。
 */
export async function rememberBrowserPassword(account: string, password: string): Promise<void> {
  if (typeof window === 'undefined' || typeof navigator === 'undefined') return
  const normalizedAccount = account.trim()
  const PasswordCredential = (window as unknown as { PasswordCredential?: PasswordCredentialConstructor }).PasswordCredential
  if (!normalizedAccount || !password || !navigator.credentials?.store || !PasswordCredential) return
  try {
    await navigator.credentials.store(new PasswordCredential({ id: normalizedAccount, password, name: normalizedAccount }))
  } catch {
    // 浏览器未开启密码保存或用户取消时忽略
  }
}