# Local Cloud acceptance instance

Run this command from the IONOS data model repository in PowerShell 7.4 or later
with Docker Desktop running in Linux container mode.

```powershell
.\.dev\preview\Start-CloudPreview.ps1
```

Keep the prepared `itop-development-3-3` and `iTop-br-cloud-datamodel`
checkouts alongside `iTop-br-ionos-cloud-datamodel`. The development checkout
supplies the Compose runtime, the unpacked iTop distribution under `itop/web`,
the installation profile and `extensions/teemip-core-ip-mgmt`.
The script mounts the Cloud modules from both model working trees read-only.

Open <http://localhost:8081/>. Administrator credentials and setup artifacts
live under the IONOS checkout in the Git-ignored `.tmp/cloud-preview/`
directory. On an existing preview, the first run copies the previous local
`.env` from the development checkout and reuses the dedicated Docker volumes.
On a fresh installation it creates the credentials in the IONOS checkout.

Run the same command after a model change to compile the model, refresh Apache
and add missing examples. The Frankfurt VDC includes a VM with a detachable data volume, a spare volume, LANs, gateways and
a network load balancer with a public TeemIP listener and a private backend address.
Open **Application backups** to see the application data disk and spare volume provisioned with that unit.
**Archive backups** has an empty volume list. On **Frankfurt scratch volume**, the provisioning reference is empty.

On **GH-3 Demo Network Load Balancer**, open **Orders HTTPS** to see a listener on
port 443 and two targets on port 8443, one with weight zero. **Orders administration**
uses HTTP on port 8080 at the same listener address and shares the first target endpoint.
Use **Impacts** on the balancer to follow its rules and their targets. From a target,
use **Depends on** to follow its rule back to the balancer.
Open **Frankfurt Demo Application Load Balancer** to see its public frontend and private transit LANs.
Its listener address is **203.0.113.66** and its backend address is **10.77.7.24**.
Under **Forwarding rules**, open **Orders public HTTP** (port 80). Its first HTTP rule redirects requests for
`legacy-orders.example.org` to `https://orders.example.org/` with status 301. Its second rule forwards the remaining requests to **Frankfurt Orders Pool**.
On **Orders public HTTPS** (port 443), the first HTTP rule answers `GET /ready` with status 200.
The second rule forwards to the same group. Open the group's **Used by** tab to see both forwarding actions.
The group has two members on port 8080. Both link to their TeemIP addresses.
**10.77.7.71** has weight 100 and **10.77.7.72** has weight 0 with maintenance enabled.
Open **Frankfurt Classic A** in **Demo VDC Frankfurt** to see its TeemIP address
and the transit NIC on **Frankfurt Demo VM**. **Frankfurt Classic B** has no members.
The VM's management NIC belongs to neither balancer.

Open **Frankfurt Demo VM** to see its **Frankfurt VM baseline** group. Its transit NIC lists **Frankfurt transit ingress**. The management NIC has no direct group assignment and has its own ICMP rule. The transit group's **HTTPS from partner network** rule shows the external source prefix and port 443.

Open **Frankfurt Shared Services** under Private Cross Connects to see two private LANs,
each numbered `1` in its own Frankfurt VDC.

Open **Configuration Management > Cloud infrastructure > Storage and backup** and select the Cloud NAS badge.
**Frankfurt Application NAS** belongs to **Demo VDC Frankfurt** on **Frankfurt Application LAN**.
**Frankfurt Services NAS** belongs to **Demo VDC Frankfurt Services** on **Frankfurt Services LAN**.
Their service addresses are **10.77.1.40** and **10.77.1.41**, respectively.
Open the file systems tab on each NAS to compare the two **orders-archive** exports.
Each export path is the UUID of its own share. The application export has a quota of 524288 MiB (512 GiB). The services export has a quota of zero (disabled).

Open **Portal certificate renewal** to compare its two issued certificates.
**Uploaded mail certificate** has its own validity period and no renewal configuration.

Open **Data administration → Audit → Cloud inventory**. Follow the SSH and Remote Desktop findings to
**Demo SSH review** and **Demo Remote Desktop review**. These synthetic rules only document example configurations.
The certificate windows are evaluated at audit time, so the results change as the examples age.
