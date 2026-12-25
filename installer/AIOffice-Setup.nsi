; =====================================================================
;  AI Office — installer untuk Word, Excel, dan PowerPoint (Windows)
;  Dibuat oleh Dr. Andri Eko Prabowo, S.Pd., M.Pd.
;
;  Cara kerja: menyalin manifest ke %LOCALAPPDATA%\AIOffice lalu
;  mendaftarkannya di registry pengguna (HKCU\...\WEF\Developer),
;  sehingga tombol "AI Office" otomatis muncul di tab Home.
;  Tidak butuh hak admin dan tidak butuh shared folder.
;
;  Build (Windows/Linux, NSIS 3):
;     makensis AIOffice-Setup.nsi
;  Build dengan alamat hosting tertanam (pengguna tidak perlu mengetik):
;     makensis -DHOST_URL=https://namasitus.netlify.app AIOffice-Setup.nsi
;  Instal senyap (untuk dibagikan massal):
;     AIOffice-Setup.exe /S /URL=https://namasitus.netlify.app
; =====================================================================

Unicode true
!include "MUI2.nsh"
!include "nsDialogs.nsh"
!include "LogicLib.nsh"
!include "FileFunc.nsh"
!include "TextFunc.nsh"
!include "WordFunc.nsh"

!define APPNAME   "AI Office"
!define COMPANY   "Dr. Andri Eko Prabowo, S.Pd., M.Pd."
!define VERSION   "1.13.0"
!define ADDIN_ID  "ea9bd5aa-4f83-4ab9-8ca5-9d6cc9ba6534"
!define DEVKEY    "Software\Microsoft\Office\16.0\WEF\Developer"
!define UNINSTKEY "Software\Microsoft\Windows\CurrentVersion\Uninstall\AIOffice"
!ifndef HOST_URL
  !define HOST_URL ""
!endif

Name "${APPNAME}"
OutFile "AIOffice-Setup.exe"
InstallDir "$LOCALAPPDATA\AIOffice"
RequestExecutionLevel user
SetCompressor /SOLID lzma
; Situs boleh menempelkan alamatnya di ujung file installer saat diunduh, jadi pemeriksaan CRC dimatikan.
CRCCheck off
BrandingText "${APPNAME} ${VERSION} — ${COMPANY}"
VIProductVersion "${VERSION}.0"
VIAddVersionKey "ProductName" "${APPNAME}"
VIAddVersionKey "CompanyName" "${COMPANY}"
VIAddVersionKey "FileDescription" "Pemasang add-in AI Office untuk Word, Excel, dan PowerPoint"
VIAddVersionKey "FileVersion" "${VERSION}"
VIAddVersionKey "LegalCopyright" "${COMPANY}"

!define MUI_ICON   "icon.ico"
!define MUI_UNICON "icon.ico"
!define MUI_ABORTWARNING
!define MUI_WELCOMEPAGE_TITLE "Pemasangan AI Office"
!define MUI_WELCOMEPAGE_TEXT "Pemasang ini akan menambahkan tombol AI Office ke tab Home di Microsoft Word, Excel, dan PowerPoint.$\r$\n$\r$\nTutup Word, Excel, dan PowerPoint sebelum melanjutkan.$\r$\n$\r$\nAdd-in ini dibuat oleh ${COMPANY}."
!define MUI_FINISHPAGE_TITLE "AI Office sudah terpasang"
!define MUI_FINISHPAGE_TEXT "Buka Word, Excel, atau PowerPoint. Tombol AI Office ada di tab Home.$\r$\n$\r$\nJika belum muncul, tutup aplikasinya sepenuhnya lalu buka lagi."

Var UrlField
Var HostUrl
Var UrlSource   ; "baked" | "param" | "trailer" | "zone" | ""

!insertmacro MUI_PAGE_WELCOME
Page custom UrlPageShow UrlPageLeave
!insertmacro MUI_PAGE_INSTFILES
!insertmacro MUI_PAGE_FINISH
!insertmacro MUI_UNPAGE_CONFIRM
!insertmacro MUI_UNPAGE_INSTFILES
!insertmacro MUI_LANGUAGE "Indonesian"

; ---------------------------------------------------------------------
Function .onInit
  StrCpy $HostUrl "${HOST_URL}"
  StrCpy $UrlSource ""
  ${If} $HostUrl != ""
    StrCpy $UrlSource "baked"
  ${EndIf}
  ${GetParameters} $0
  ClearErrors
  ${GetOptions} $0 "/URL=" $1
  ${IfNot} ${Errors}
    StrCpy $HostUrl $1
    StrCpy $UrlSource "param"
  ${EndIf}
  ; Alamat situs yang ditempelkan server saat installer diunduh (Cloudflare _worker.js)
  ${If} $HostUrl == ""
    Call ReadTrailer
  ${EndIf}
  ; Alamat unduhan yang dicatat Windows (Zone.Identifier) - perlu dikonfirmasi pengguna
  ${If} $HostUrl == ""
    Call ReadZone
  ${EndIf}
  ${If} $HostUrl != ""
    Call NormalizeUrl
  ${EndIf}
  ; Pemasangan senyap wajib punya alamat
  ${If} ${Silent}
  ${AndIf} $HostUrl == ""
    Abort
  ${EndIf}
FunctionEnd

; Halaman isian alamat hosting (dilewati jika alamat sudah tertanam)
Function UrlPageShow
  ${If} $UrlSource == "baked"
  ${OrIf} $UrlSource == "param"
  ${OrIf} $UrlSource == "trailer"
    Abort
  ${EndIf}
  !insertmacro MUI_HEADER_TEXT "Alamat hosting add-in" "Alamat HTTPS tempat file taskpane.html di-hosting."
  nsDialogs::Create 1018
  Pop $0
  ${NSD_CreateLabel} 0 0 100% 36u "Alamat situs AI Office (alamat tempat Anda mengunduh installer ini). Periksa lalu klik Berikutnya. Contoh:$\r$\nhttps://nama-proyek.pages.dev"
  Pop $0
  ${NSD_CreateText} 0 44u 100% 13u "$HostUrl"
  Pop $UrlField
  ${NSD_CreateLabel} 0 64u 100% 30u "Cek dulu: alamat ini harus bisa dibuka di browser dan menampilkan dashboard AI Office."
  Pop $0
  nsDialogs::Show
FunctionEnd

Function UrlPageLeave
  ${NSD_GetText} $UrlField $HostUrl
  Call NormalizeUrl
  StrCpy $0 $HostUrl 8
  ${If} $0 != "https://"
    MessageBox MB_ICONEXCLAMATION "Alamat harus diawali https://"
    Abort
  ${EndIf}
  StrLen $1 $HostUrl
  ${If} $1 < 12
    MessageBox MB_ICONEXCLAMATION "Alamat belum lengkap."
    Abort
  ${EndIf}
FunctionEnd

; Baca "AIOHOST:https://…" dari 256 byte terakhir file installer
Function ReadTrailer
  ClearErrors
  FileOpen $0 "$EXEPATH" r
  IfErrors rt_done
  FileSeek $0 -256 END
  FileRead $0 $1 256
  FileClose $0
  StrCpy $2 $1 8
  ${If} $2 == "AIOHOST:"
    StrCpy $1 $1 "" 8
    ${TrimNewLines} "$1" $1
    StrCpy $2 $1 8
    ${If} $2 == "https://"
      StrCpy $HostUrl $1
      StrCpy $UrlSource "trailer"
    ${EndIf}
  ${EndIf}
  rt_done:
FunctionEnd

; Baca HostUrl= dari Zone.Identifier (dicatat Windows saat file diunduh dari internet)
Function ReadZone
  ClearErrors
  FileOpen $0 "$EXEPATH:Zone.Identifier" r
  IfErrors rz_done
  rz_loop:
    ClearErrors
    FileRead $0 $1
    IfErrors rz_close
    StrCpy $2 $1 16
    ${If} $2 == "HostUrl=https://"
      StrCpy $1 $1 "" 16
      ${TrimNewLines} "$1" $1
      ; ambil bagian sebelum /download/ (mendukung alamat bersubfolder seperti nama.github.io/repo)
      ${WordFind} "$1" "/download/" "+1{" $3
      ${If} $3 == $1
        ${WordFind} "$1" "/" "+1" $3
      ${EndIf}
      ; abaikan layanan unduhan pihak ketiga (alamatnya bukan situs AI Office)
      Push $3
      Call IsThirdPartyHost
      Pop $4
      ${If} $4 == "0"
        StrCpy $HostUrl "https://$3"
        StrCpy $UrlSource "zone"
      ${EndIf}
      Goto rz_close
    ${EndIf}
    Goto rz_loop
  rz_close:
  FileClose $0
  rz_done:
FunctionEnd

Function IsThirdPartyHost
  Exch $0
  Push $1
  StrCpy $1 "0"
  ${WordFind} "$0" "githubusercontent" "E+1{" $R9
  IfErrors +2
  StrCpy $1 "1"
  ${WordFind} "$0" "github.com" "E+1{" $R9
  IfErrors +2
  StrCpy $1 "1"
  ${WordFind} "$0" "google" "E+1{" $R9
  IfErrors +2
  StrCpy $1 "1"
  ${WordFind} "$0" "dropbox" "E+1{" $R9
  IfErrors +2
  StrCpy $1 "1"
  ${WordFind} "$0" "sharepoint" "E+1{" $R9
  IfErrors +2
  StrCpy $1 "1"
  ${WordFind} "$0" "onedrive" "E+1{" $R9
  IfErrors +2
  StrCpy $1 "1"
  StrCpy $0 $1
  Pop $1
  Exch $0
FunctionEnd

; Buang spasi dan garis miring / "taskpane.html" di akhir
Function NormalizeUrl
  loop:
    StrCpy $0 $HostUrl 1 -1
    ${If} $0 == "/"
    ${OrIf} $0 == " "
      StrCpy $HostUrl $HostUrl -1
      Goto loop
    ${EndIf}
  StrCpy $0 $HostUrl 14 -14
  ${If} $0 == "/taskpane.html"
    StrCpy $HostUrl $HostUrl -14
    Goto loop
  ${EndIf}
  StrCpy $0 $HostUrl 9 -9
  ${If} $0 == "/taskpane"
    StrCpy $HostUrl $HostUrl -9
    Goto loop
  ${EndIf}
  StrCpy $0 $HostUrl 11 -11
  ${If} $0 == "/index.html"
    StrCpy $HostUrl $HostUrl -11
    Goto loop
  ${EndIf}
  lead:
    StrCpy $0 $HostUrl 1
    ${If} $0 == " "
      StrCpy $HostUrl $HostUrl "" 1
      Goto lead
    ${EndIf}
FunctionEnd

; Minta pengguna menutup aplikasi Office yang masih berjalan
!macro WaitClosed EXE LABEL ID
  wait_${ID}:
    nsExec::ExecToStack 'cmd /c tasklist /NH /FI "IMAGENAME eq ${EXE}" | find /I "${EXE}"'
    Pop $0
    Pop $1
    StrCmp $0 "0" 0 done_${ID}
    IfSilent done_${ID}
    MessageBox MB_RETRYCANCEL|MB_ICONINFORMATION "${LABEL} masih terbuka. Simpan pekerjaanmu, tutup ${LABEL}, lalu klik Retry.$\r$\n$\r$\n(Klik Cancel untuk tetap lanjut; tombol akan muncul setelah ${LABEL} dibuka ulang.)" IDRETRY wait_${ID}
  done_${ID}:
!macroend

; ---------------------------------------------------------------------
Section "Install"
  Call NormalizeUrl
  !insertmacro WaitClosed "WINWORD.EXE"  "Word" w
  !insertmacro WaitClosed "EXCEL.EXE"    "Excel" x
  !insertmacro WaitClosed "POWERPNT.EXE" "PowerPoint" p

  SetOutPath "$INSTDIR"
  File "manifest-template.xml"
  File "icon.ico"

  ; Buat manifest.xml dengan alamat hosting yang benar
  DetailPrint "Membuat manifest untuk $HostUrl"
  nsExec::ExecToLog `powershell -NoProfile -ExecutionPolicy Bypass -Command "$$t = [IO.File]::ReadAllText('$INSTDIR\manifest-template.xml'); $$t = $$t.Replace('https://YOUR-HOST', '$HostUrl'); [IO.File]::WriteAllText('$INSTDIR\manifest.xml', $$t, (New-Object Text.UTF8Encoding $$false))"`
  Pop $0
  ${IfNot} ${FileExists} "$INSTDIR\manifest.xml"
    MessageBox MB_ICONSTOP "Gagal membuat manifest.xml (PowerShell tidak tersedia atau diblokir)."
    Abort
  ${EndIf}
  Delete "$INSTDIR\manifest-template.xml"

  ; Daftarkan add-in untuk pengguna ini (berlaku untuk Word, Excel, PowerPoint)
  WriteRegStr HKCU "${DEVKEY}" "${ADDIN_ID}" "$INSTDIR\manifest.xml"

  ; Hapus cache add-in lama supaya Office membaca manifest terbaru
  DetailPrint "Membersihkan cache add-in Office"
  RMDir /r "$LOCALAPPDATA\Microsoft\Office\16.0\Wef"

  ; Info untuk Apps & Features (uninstall)
  WriteUninstaller "$INSTDIR\Uninstall.exe"
  WriteRegStr   HKCU "${UNINSTKEY}" "DisplayName"     "${APPNAME} (add-in Word, Excel, PowerPoint)"
  WriteRegStr   HKCU "${UNINSTKEY}" "DisplayVersion"  "${VERSION}"
  WriteRegStr   HKCU "${UNINSTKEY}" "Publisher"       "${COMPANY}"
  WriteRegStr   HKCU "${UNINSTKEY}" "DisplayIcon"     "$INSTDIR\icon.ico"
  WriteRegStr   HKCU "${UNINSTKEY}" "UninstallString" '"$INSTDIR\Uninstall.exe"'
  WriteRegStr   HKCU "${UNINSTKEY}" "URLInfoAbout"    "$HostUrl/taskpane.html"
  WriteRegDWORD HKCU "${UNINSTKEY}" "NoModify" 1
  WriteRegDWORD HKCU "${UNINSTKEY}" "NoRepair" 1
SectionEnd

Section "Uninstall"
  DeleteRegValue HKCU "${DEVKEY}" "${ADDIN_ID}"
  DeleteRegKey   HKCU "${UNINSTKEY}"
  RMDir /r "$LOCALAPPDATA\Microsoft\Office\16.0\Wef"
  Delete "$INSTDIR\manifest.xml"
  Delete "$INSTDIR\icon.ico"
  Delete "$INSTDIR\Uninstall.exe"
  RMDir "$INSTDIR"
SectionEnd
