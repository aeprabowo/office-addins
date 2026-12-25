#!/usr/bin/env python3
"""Buat manifest.xml (situs) dan installer/manifest-template.xml dari satu sumber."""
import sys, os
VERSION = sys.argv[1] if len(sys.argv) > 1 else "1.13.0.0"
SITE_URL = (sys.argv[2] if len(sys.argv) > 2 else "https://ai-office-addins.pages.dev").rstrip("/")
HERE = os.path.dirname(os.path.abspath(__file__))

ICON = """<Icon><bt:Image size="16" resid="Icon.16"/><bt:Image size="32" resid="Icon.32"/><bt:Image size="80" resid="Icon.80"/></Icon>"""
def pane_button():
    return f"""<Control xsi:type="Button" id="AIOffice.OpenPane">
                  <Label resid="Button.Label"/>
                  <Supertip><Title resid="Button.Label"/><Description resid="Button.Tooltip"/></Supertip>
                  {ICON}
                  <Action xsi:type="ShowTaskpane"><TaskpaneId>AIOfficePane</TaskpaneId><SourceLocation resid="Taskpane.Url"/></Action>
                </Control>"""
def item(fid, label, prefix):
    return f"""<Item id="{prefix}.{fid}">
                      <Label resid="{fid}.Label"/>
                      <Supertip><Title resid="{fid}.Label"/><Description resid="{fid}.Tip"/></Supertip>
                      {ICON}
                      <Action xsi:type="ExecuteFunction"><FunctionName>{fid}</FunctionName></Action>
                    </Item>"""
def menu(mid, label_res, items):
    return f"""<Control xsi:type="Menu" id="{mid}">
                  <Label resid="{label_res}"/>
                  <Supertip><Title resid="{label_res}"/><Description resid="Menu.Tip"/></Supertip>
                  {ICON}
                  <Items>
                    {"".join(item(f, l, mid) for f, l, t in items)}
                  </Items>
                </Control>"""

WORD = [("aioWordFix", "Perbaiki tata bahasa", "Perbaiki ejaan dan tata bahasa teks yang diseleksi (langsung diganti)."),
        ("aioWordParaphrase", "Parafrase", "Tulis ulang teks yang diseleksi agar lebih jelas."),
        ("aioWordFormal", "Jadikan formal", "Ubah teks yang diseleksi menjadi bahasa formal."),
        ("aioWordSummary", "Ringkas seleksi", "Ringkas teks yang diseleksi; hasil ditampilkan dulu."),
        ("aioWordContinue", "Lanjutkan tulisan", "Tulis 1–2 paragraf lanjutan setelah seleksi."),
        ("aioWordTranslate", "Terjemahkan", "Terjemahkan teks yang diseleksi (Indonesia ↔ Inggris)."),
        ("aioAsk", "Tanya AI…", "Ketik perintah bebas; AI membaca seleksi atau seluruh dokumen.")]
EXCEL = [("aioXlFormula", "Buat rumus…", "Jelaskan kebutuhan; rumus ditulis ke sel kosong dan diperiksa otomatis."),
         ("aioXlFill", "Isi kolom dengan AI…", "Proses setiap baris data yang diseleksi dan tulis hasilnya di kolom baru."),
         ("aioXlChart", "Buat grafik", "Buat grafik yang paling tepat dari data yang diseleksi."),
         ("aioXlExplain", "Jelaskan data", "Analisis singkat data yang diseleksi."),
         ("aioAsk", "Tanya AI…", "Ketik perintah bebas; AI membaca sel yang diseleksi.")]

def host(xsi, items, ctxmenu):
    group_controls = pane_button() + ("\n                " + menu("AIOffice.Quick", "Menu.Label", items) if items else "")
    ctx = ""
    if ctxmenu:
        ctx = f"""
          <ExtensionPoint xsi:type="ContextMenu">
            <OfficeMenu id="{ctxmenu}">
              {menu("AIOffice.Ctx", "Ctx.Label", items)}
            </OfficeMenu>
          </ExtensionPoint>"""
    return f"""      <Host xsi:type="{xsi}">
        <DesktopFormFactor>
          <GetStarted>
            <Title resid="GetStarted.Title"/>
            <Description resid="GetStarted.Description"/>
            <LearnMoreUrl resid="Taskpane.Url"/>
          </GetStarted>
          <FunctionFile resid="Commands.Url"/>
          <ExtensionPoint xsi:type="PrimaryCommandSurface">
            <OfficeTab id="TabHome">
              <Group id="AIOffice.Group">
                <Label resid="Group.Label"/>
                {ICON}
                {group_controls}
              </Group>
            </OfficeTab>
          </ExtensionPoint>{ctx}
        </DesktopFormFactor>
      </Host>
"""

def strings(items):
    seen, short, long_ = set(), [], []
    for f, l, t in items:
        if f in seen: continue
        seen.add(f)
        short.append(f'        <bt:String id="{f}.Label" DefaultValue="{l}"/>')
        long_.append(f'        <bt:String id="{f}.Tip" DefaultValue="{t}"/>')
    return "\n".join(short), "\n".join(long_)

def build(host_url, note):
    s, l = strings(WORD + EXCEL)
    return f"""<?xml version="1.0" encoding="UTF-8"?>
<!--
  Satu add-in untuk Word, Excel, dan PowerPoint (Office 2016 ke atas, Microsoft 365, dan Office di web).
  {note}
-->
<OfficeApp xmlns="http://schemas.microsoft.com/office/appforoffice/1.1"
           xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
           xmlns:bt="http://schemas.microsoft.com/office/officeappbasictypes/1.0"
           xmlns:ov="http://schemas.microsoft.com/office/taskpaneappversionoverrides"
           xsi:type="TaskPaneApp">
  <Id>ea9bd5aa-4f83-4ab9-8ca5-9d6cc9ba6534</Id>
  <Version>{VERSION}</Version>
  <ProviderName>Pribadi</ProviderName>
  <DefaultLocale>id-ID</DefaultLocale>
  <DisplayName DefaultValue="AI Office"/>
  <Description DefaultValue="Baca dan tulis dokumen Word, Excel, dan PowerPoint dengan AI."/>
  <IconUrl DefaultValue="{host_url}/assets/icon-32.png"/>
  <HighResolutionIconUrl DefaultValue="{host_url}/assets/icon-64.png"/>
  <SupportUrl DefaultValue="{host_url}/"/>
  <AppDomains>
    <AppDomain>{host_url}</AppDomain>
  </AppDomains>
  <Hosts>
    <Host Name="Document"/>
    <Host Name="Workbook"/>
    <Host Name="Presentation"/>
  </Hosts>
  <DefaultSettings>
    <SourceLocation DefaultValue="{host_url}/taskpane"/>
  </DefaultSettings>
  <Permissions>ReadWriteDocument</Permissions>

  <VersionOverrides xmlns="http://schemas.microsoft.com/office/taskpaneappversionoverrides" xsi:type="VersionOverridesV1_0">
    <Hosts>
{host("Document", WORD, "ContextMenuText")}{host("Workbook", EXCEL, "ContextMenuCell")}{host("Presentation", [], None)}    </Hosts>
    <Resources>
      <bt:Images>
        <bt:Image id="Icon.16" DefaultValue="{host_url}/assets/icon-16.png"/>
        <bt:Image id="Icon.32" DefaultValue="{host_url}/assets/icon-32.png"/>
        <bt:Image id="Icon.80" DefaultValue="{host_url}/assets/icon-80.png"/>
      </bt:Images>
      <bt:Urls>
        <bt:Url id="Commands.Url" DefaultValue="{host_url}/commands"/>
        <bt:Url id="Taskpane.Url" DefaultValue="{host_url}/taskpane"/>
      </bt:Urls>
      <bt:ShortStrings>
        <bt:String id="GetStarted.Title" DefaultValue="AI Office siap dipakai"/>
        <bt:String id="Group.Label" DefaultValue="AI"/>
        <bt:String id="Button.Label" DefaultValue="AI Office"/>
        <bt:String id="Menu.Label" DefaultValue="Aksi cepat AI"/>
        <bt:String id="Ctx.Label" DefaultValue="AI Office"/>
{s}
      </bt:ShortStrings>
      <bt:LongStrings>
        <bt:String id="GetStarted.Description" DefaultValue="Klik tombol AI Office di tab Home untuk membuka panel, atau klik kanan teks/sel untuk aksi cepat AI."/>
        <bt:String id="Button.Tooltip" DefaultValue="Buka panel AI untuk membaca, meringkas, dan menulis langsung di file ini."/>
        <bt:String id="Menu.Tip" DefaultValue="Aksi AI langsung pada teks atau sel yang diseleksi, tanpa membuka panel."/>
{l}
      </bt:LongStrings>
    </Resources>
  </VersionOverrides>
</OfficeApp>
"""

open(os.path.join(HERE, "site", "manifest.xml"), "w", encoding="utf-8").write(
    build(SITE_URL, f'Jika di-hosting di alamat lain, GANTI semua "{SITE_URL}" dengan alamat HTTPS Anda (tombol unduh manifest di dashboard melakukannya otomatis).'))
open(os.path.join(HERE, "installer", "manifest-template.xml"), "w", encoding="utf-8").write(
    build("https://YOUR-HOST", 'GANTI semua "https://YOUR-HOST" dengan alamat HTTPS tempat folder ini di-hosting.'))
print("manifest", VERSION)
