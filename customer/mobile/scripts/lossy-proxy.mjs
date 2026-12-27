// TLS in front of a local server, for scripts/check-server.sh: the app's HttpWire speaks https only, and here an answer can
// get lost the way it does on a phone. POST <any path>/__lose: the server hears the next request, its answer never arrives.
// POST <any path>/__cut: the next request does not even reach the server.
//   node lossy-proxy.mjs <port> <backend port> <key file> <certificate file>
import { readFileSync } from 'node:fs'
import http from 'node:http'
import https from 'node:https'

const [port, backend, key, cert] = process.argv.slice(2)
let next = 'pass'
let sender = 2

https
  .createServer({ key: readFileSync(key), cert: readFileSync(cert) }, (request, response) => {
    const order = /\/__(lose|cut)$/.exec(request.url)?.[1]
    if (order) {
      next = order
      return response.end('{}')
    }
    const fate = next
    next = 'pass'
    if (fate === 'cut') return request.socket.destroy()
    // Every code is asked for from another address: the server lets one address ask once a minute
    if (request.url.endsWith('/send-code')) sender += 1
    const onward = http.request(
      { host: '127.0.0.1', port: backend, localAddress: `127.0.0.${sender}`, method: request.method, path: request.url, headers: request.headers },
      (answer) => {
        if (fate === 'pass') {
          response.writeHead(answer.statusCode, answer.headers)
          return answer.pipe(response)
        }
        answer.resume()
        answer.on('end', () => request.socket.destroy())
      },
    )
    onward.on('error', () => request.socket.destroy())
    request.pipe(onward)
  })
  .listen(Number(port), '127.0.0.1', () => console.log('ready'))
