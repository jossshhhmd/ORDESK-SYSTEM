from pathlib import Path
import socketserver, ssl, subprocess, os, threading, json

work=Path(__file__).resolve().parent
php=r'C:\xampp\php\php.exe'
openssl=r'C:\xampp\apache\bin\openssl.exe'
cert=work/'cert.pem'; key=work/'key.pem'
config=work/'openssl.cnf'; config.write_text('[req]\ndistinguished_name=dn\n[dn]\n')
subprocess.run([openssl,'req','-config',str(config),'-x509','-newkey','rsa:2048','-nodes','-keyout',str(key),'-out',str(cert),'-days','1','-subj','/CN=localhost','-addext','subjectAltName=DNS:localhost'],check=True,capture_output=True)
messages=[]; auths=[]
class Handler(socketserver.StreamRequestHandler):
    def handle(self):
        def reply(s): self.wfile.write(s.encode()+b'\r\n'); self.wfile.flush()
        reply('220 localhost test SMTP')
        while raw:=self.rfile.readline():
            line=raw.decode().strip(); cmd=line.split(' ')[0].upper()
            if cmd=='EHLO': reply('250-localhost\r\n250-STARTTLS\r\n250 AUTH LOGIN')
            elif cmd=='STARTTLS':
                reply('220 Start TLS')
                ctx=ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER); ctx.load_cert_chain(cert,key)
                self.connection=ctx.wrap_socket(self.connection,server_side=True)
                self.rfile=self.connection.makefile('rb'); self.wfile=self.connection.makefile('wb')
            elif cmd=='AUTH':
                reply('334 VXNlcm5hbWU6'); self.rfile.readline()
                reply('334 UGFzc3dvcmQ6'); self.rfile.readline(); auths.append(1)
                reply('535 rejected secret-SHOULD-NOT-LOG' if self.server.fail else '235 Authenticated')
            elif cmd in ('MAIL','RCPT','RSET'): reply('250 OK')
            elif cmd=='DATA':
                reply('354 Send data'); data=[]
                while (row:=self.rfile.readline())!=b'.\r\n':
                    if not row: break
                    data.append(row)
                messages.append(b''.join(data).decode()); reply('250 Queued')
            elif cmd=='QUIT': reply('221 Bye'); break
            else: reply('500 Unknown')
class Server(socketserver.ThreadingTCPServer):
    allow_reuse_address=True
    daemon_threads=True
with Server(('127.0.0.1',0),Handler) as server:
    threading.Thread(target=server.serve_forever,daemon=True).start()
    env=os.environ.copy()
    env.update(ORDESK_STOCK_MAIL_ENABLED='1',ORDESK_STOCK_MAIL_TO='Inventorymanagement.2log@gmail.com',ORDESK_SMTP_FROM='sender@example.com',ORDESK_SMTP_USER='sender@example.com',ORDESK_SMTP_PASS='secret-SHOULD-NOT-LOG',ORDESK_SMTP_HOST='localhost',ORDESK_SMTP_PORT=str(server.server_address[1]),ORDESK_PUBLIC_BASE_URL='https://ordesk.example.com/app')
    results=[]
    for scenario,count in [('new',1),('approval',2),('failure',0)]:
        server.fail=scenario=='failure'; messages.clear(); auths.clear()
        proc=subprocess.run([php,'-n','-d',r'extension_dir=C:\xampp\php\ext','-d','extension=openssl','-d',f'openssl.cafile={cert}','-d','display_errors=stderr',str(work/'check.php'),scenario],env=env,text=True,capture_output=True)
        if proc.returncode: raise RuntimeError(proc.stdout+proc.stderr)
        result=json.loads(proc.stdout)
        assert len(messages)==count,(scenario,len(messages),proc.stderr)
        assert len(auths)==(2 if scenario=='failure' else count), 'one SMTP attempt per successful event'
        if scenario=='failure':
            assert proc.stderr.count('[ORDESK][stock_mail] send_failed')==2
            assert 'secret-SHOULD-NOT-LOG' not in proc.stderr
        else:
            assert not proc.stderr,proc.stderr
            for message in messages:
                assert 'Inventorymanagement.2log@gmail.com' in message
                assert 'https://ordesk.example.com/app/stock_requests.php?mode=manager&request_id=' in message
                assert 'Paper <box>' in message and '4 pcs' in message
            if scenario=='approval':
                assert 'Approved:' in messages[0] and '2 pcs' in messages[1]
        result.update(smtp_messages=len(messages),smtp_attempts=len(auths)); results.append(result)
    server.shutdown()
(work/'checks.json').write_text(json.dumps(results,indent=2))
print(json.dumps(results,indent=2))
