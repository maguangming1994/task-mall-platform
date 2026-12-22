// File names double as server configuration keys, even for identical SVGs.
module.exports = function verifyTabIcons(files) {
  const paths = new Set(files)
  for (const name of ['home', 'tasks', 'mall', 'community', 'discover', 'message', 'account']) {
    for (const state of ['', '-active']) {
      const file = 'static/icons/tabbar-' + name + state + '.svg'
      if (!paths.has(file)) throw Error('Missing configurable tab icon: ' + file)
    }
  }
}
