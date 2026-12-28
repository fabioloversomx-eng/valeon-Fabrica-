# Cotizaciones de valefab.mx al instante (Fabio 27/12/2026: "la cotización tiene que llegar enseguida").
# Corre en el PC de Fabio junto al puente de WhatsApp (AVVIA-WhatsApp-Valeon.bat la arranca).
# Cada 45 segundos mira las cotizaciones nuevas del sitio y, con el número Valeon de este PC,
# manda la cotización al cliente y la copia al grupo "Oficina playa Valefab".
# Los recibos que el sitio no pudo leer los deja a la tarea de cada hora (Claude los lee).
import json, os, sys, time, hashlib, urllib.request, urllib.error, datetime

KEY = "vf7Kq2"
SITE = "https://valefab.mx"
BRIDGE = "http://127.0.0.1:8080/api/send"
GRUPO = "120363419903788280@g.us"
DIR = os.path.dirname(os.path.abspath(__file__))
STATE = os.path.join(DIR, "avvisa-subito-estado.json")
LOG = os.path.join(DIR, "avvisa-subito.log")
UA = {"User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) valefab-avisos"}


def log(*a):
    line = datetime.datetime.now().strftime("%d/%m %H:%M:%S ") + " ".join(str(x) for x in a)
    try:
        print(line)
    except UnicodeEncodeError:
        print(line.encode('ascii', 'replace').decode())
    try:
        with open(LOG, "a", encoding="utf-8") as f:
            f.write(line + "\n")
    except OSError:
        pass


def get(url, timeout=30):
    req = urllib.request.Request(url, headers=UA)
    with urllib.request.urlopen(req, timeout=timeout) as r:
        return r.status, r.read()


def mxn(v):
    try:
        return "${:,.0f}".format(float(v))
    except (TypeError, ValueError):
        return ""


def send(to, text, media=""):
    d = {"recipient": to, "message": text}
    if media:
        d["media_path"] = media
    body = json.dumps(d).encode()
    req = urllib.request.Request(BRIDGE, data=body, headers={"Content-Type": "application/json"})
    try:
        with urllib.request.urlopen(req, timeout=60) as r:
            return json.loads(r.read() or b"{}").get("success", False)
    except urllib.error.HTTPError as e:  # el puente respondió pero no pudo mandar
        try:
            log("No se pudo mandar a", to, ":", json.loads(e.read() or b"{}").get("message"))
        except Exception:
            log("No se pudo mandar a", to, ":", e)
        return False
    except (urllib.error.URLError, OSError, ValueError) as e:
        log("WhatsApp no responde:", e)
        return None  # puente apagado: reintentar después


def destino(tel):
    d = "".join(c for c in str(tel) if c.isdigit())
    if len(d) == 10:
        if len(set(d)) == 1 or d in ("1234567890", "9840000000"):
            return None, d
        return "52" + d, d
    if len(d) > 10:
        return d, d  # extranjero con prefijo
    return None, d


def pdf_link(num, tel_digits):
    """Descarga el PDF de la cotización (lo sube la página). Devuelve (url, ruta local) o ("", "")."""
    k = hashlib.sha256(f"{num}|{tel_digits}".encode()).hexdigest()[:10]
    url = f"{SITE}/cot/{num}-{k}.pdf"
    for _ in range(3):
        try:
            st, data = get(url, 30)
            if st == 200 and data[:4] == b"%PDF":
                os.makedirs(os.path.join(DIR, "cot"), exist_ok=True)
                ruta = os.path.join(DIR, "cot", f"Cotizacion_Valefab_{num}.pdf")
                with open(ruta, "wb") as f:
                    f.write(data)
                return url, ruta
        except Exception:
            pass
        time.sleep(5)
    return "", ""


def cuando_simple(c):
    t = (c or "").replace(" · ", ", ").replace("Mañana (9 a 12)", "en la mañana (9 a 12)")
    return t[:1].lower() + t[1:]


def mensajes(c, link, ok_cliente):
    nombre = (c.get("nombre") or "").strip().split(" ")[0].title()
    en = c.get("idioma") == "en"
    llamada = c.get("prefiere") == "llamada"
    medida = bool(c.get("medida"))
    pan, kw, precio = c.get("paneles"), c.get("kw"), mxn(c.get("precio"))
    if en:
        lines = [f"Hi {nombre} 👋 this is Valefab Solar, from Playa del Carmen.",
                 "Here is, in PDF, the quote you requested on our website 📄"]
        if link: lines.append(link)
        lines.append("☀️ Your consumption needs more than 50 panels: we'll prepare a custom quote with a free technical visit." if medida
                     else f"☀️ {pan} Valeon 640 W panels · {kw} kW · {precio} incl. VAT, installed, CFE paperwork included")
        lines.append(f"We'll call you {cuando_simple(c.get('cuando'))} as you asked, to book the free technical visit 🙂" if llamada
                     else "Johana, from our team, will call you today to answer your questions 🙂")
    else:
        lines = [f"Hola {nombre} 👋 le escribimos de Valefab Solar, de Playa del Carmen.",
                 "Le mando en PDF la cotización que pidió en nuestra página 📄"]
        if link: lines.append(link)
        lines.append("☀️ Su consumo necesita un sistema de más de 50 paneles: le preparamos una cotización a la medida con una visita técnica gratis." if medida
                     else f"☀️ {pan} paneles Valeon 640 W · {kw} kW · {precio} con IVA, instalado y con trámite CFE incluido")
        lines.append(f"Le llamamos {cuando_simple(c.get('cuando'))} como nos pidió, para agendar la visita técnica gratis a su casa 🙂" if llamada
                     else "Johana, de nuestro equipo, le llama hoy para resolver sus dudas 🙂")
    cliente = "\n".join(lines)

    hora = (c.get("fecha") or "")[11:16]
    g = [f"🔔 Nueva cotización en valefab.mx – {hora}",
         f"👤 {c.get('nombre') or 'sin nombre'} · WA {c.get('telefono') or '—'}",
         "☀️ más de 50 paneles, a la medida" if medida else f"☀️ {pan} paneles {kw} kW · {precio} · paga {mxn(c.get('pago')) or '—'}/bim"]
    if link: g.append(f"📄 {link}")
    if c.get("recibo"): g.append(f"🧾 Recibo: {c['recibo']}")
    if en: g.append("🇺🇸 cliente en inglés")
    if c.get("codigo"): g.append(f"🎟️ Código: {c['codigo']}")
    g.append("✅ Ya se le mandó la cotización por WhatsApp (al instante)" if ok_cliente else "⚠️ número no válido, no se le mandó nada")
    g.append(f"#{c.get('num')}")
    if ok_cliente:
        if llamada:
            g.append(f"📅 PIDE LLAMADA / VISITA: {c.get('cuando')}")
            g.append(f"👉 Zury, llámale {cuando_simple(c.get('cuando'))} y agenda la visita 📞")
        else:
            g.append("👉 Zury, llámale ahora 📞")
    return cliente, "\n".join(g)


def main():
    st = {}
    if os.path.exists(STATE):
        try:
            st = json.load(open(STATE, encoding="utf-8"))
        except ValueError:
            st = {}
    if "desde" not in st:  # primera vez: solo las nuevas desde ahora
        st["desde"] = (datetime.datetime.now() - datetime.timedelta(minutes=10)).strftime("%Y-%m-%dT%H:%M:%S")
    st.setdefault("hechas", [])
    log("Arranco. Miro cotizaciones nuevas desde", st["desde"])
    yo = os.path.abspath(__file__)
    mi_hora = os.path.getmtime(yo)
    while True:
        try:  # si Claude actualiza este archivo, me reinicio solo (sin tocar las ventanas)
            if os.path.getmtime(yo) != mi_hora:
                log("Versión nueva del programa: me reinicio")
                os.execv(sys.executable, [sys.executable, yo])
        except OSError:
            pass
        try:
            code, raw = get(f"{SITE}/cotizaciones.php?list={KEY}&since={st['desde']}")
            lista = json.loads(raw.decode("utf-8"))
        except Exception as e:
            log("No pude leer el sitio:", e)
            time.sleep(90)
            continue
        for c in lista:
            num = c.get("num") or ""
            if not num or num in st["hechas"] or num.startswith("VF-TEST"):
                continue
            if c.get("sin_leer"):
                continue  # recibo no leído: lo resuelve la tarea de cada hora
            to, tel10 = destino(c.get("telefono"))
            if not (c.get("telefono") or "").strip():
                continue  # sin teléfono: lo avisa la tarea de cada hora
            link, ruta = pdf_link(num, tel10)
            cli, grp = mensajes(c, "", bool(to))  # el PDF va como documento, no como link
            if link:
                grp = grp.replace(f"#{num}", f"📄 {link}\n#{num}")
            if to:
                r = send(to, cli, ruta)
                if r is None:
                    break  # puente apagado: reintento en el próximo giro
                log("Cliente", num, to, "ok" if r else "FALLÓ")
                if not r:
                    cli, grp = mensajes(c, link, False)
                    grp = grp.replace("⚠️ número no válido, no se le mandó nada", "⚠️ WhatsApp no aceptó el número: llamarle o escribirle a mano")
            time.sleep(4)  # pausa entre el cliente y el grupo (Fabio 28/12: la copia al grupo se perdía)
            r2 = send(GRUPO, grp, ruta)  # al grupo también el PDF, con el texto abajo
            if r2 is not True:
                time.sleep(6)
                r2 = send(GRUPO, grp, ruta)
            if r2 is None:
                break
            log("Grupo", num, "ok" if r2 else "FALLÓ")
            st["hechas"] = (st["hechas"] + [num])[-500:]
            json.dump(st, open(STATE, "w", encoding="utf-8"))
            try:
                get(f"{SITE}/cotizaciones.php?sent={KEY}&num={num}")
            except Exception as e:
                log("No pude marcar", num, e)
        time.sleep(45)


if __name__ == "__main__":
    main()
