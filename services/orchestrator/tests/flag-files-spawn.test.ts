import { describe, it, expect } from "vitest";
import path from "node:path";
import { OrchestratorService } from "../src/orchestrator.js";
import { MemoryInstanceRepository } from "../src/db/repository.js";
import { MockDockerClient } from "../src/docker/docker-client.js";

const CHALLENGES = path.resolve(__dirname, "../../../challenges");
const CORR = "11111111-2222-4333-8444-555555555555";

async function spawn(challengeId: string) {
  const docker = new MockDockerClient();
  const repo = new MemoryInstanceRepository();
  await repo.init();
  const svc = new OrchestratorService(repo, docker, CHALLENGES);
  await svc.init();
  const res = await svc.spawn({ challengeId, userId: "mhs-alpha", correlationId: CORR });
  const [id] = [...docker.injectedFilesMap.keys()];
  return { res, files: id ? (docker.injectedFilesMap.get(id) ?? []) : [] };
}

describe("T-38: berkas injeksi bilik mengikuti deskriptor tantangan", () => {
  it("tantangan 01 menerima berkas dari flag.files, dengan flag bilik itu di dalamnya", async () => {
    const { files } = await spawn("01-berkas-cadangan-terlupa");

    expect(files.map((f) => f.path)).toEqual(["/var/www/kancil/config.php.bak"]);
    for (const f of files) {
      expect(f.content).toMatch(/KANCIL\{[^}]+\}/);
      expect(f.content).not.toContain("{{flag}}");
    }
  });

  it("tantangan lain hanya menerima flag.txt miliknya, bukan berkas tantangan 01", async () => {
    for (const id of [
      "00-pengenalan-http",
      "02-pencarian-pantul-xss",
      "03-dokumen-idor",
      "04-masuk-tanpa-sandi-sqli",
      "07-kata-sandi-tersimpan-lemah",
    ]) {
      const { files } = await spawn(id);
      expect(
        files.map((f) => f.path),
        `bilik ${id}`,
      ).toEqual(["/var/www/kancil/flag.txt"]);
      expect(files[0]?.content).toMatch(/^KANCIL\{[^}]+\}$/);
    }
  });

  it("spawn gagal-tertutup bila penyuntikan gagal dan tidak meninggalkan kontainer atau jaringan", async () => {
    const docker = new MockDockerClient();
    docker.failInjection = true;
    const repo = new MemoryInstanceRepository();
    await repo.init();
    const svc = new OrchestratorService(repo, docker, CHALLENGES);
    await svc.init();

    await expect(
      svc.spawn({
        challengeId: "01-berkas-cadangan-terlupa",
        userId: "mhs-beta",
        correlationId: CORR,
      }),
    ).rejects.toThrow(/menyuntikkan/);

    expect(docker.containers.size).toBe(0);
    expect(docker.networks.size).toBe(0);
    const active = await repo.listActiveInstances();
    expect(active).toEqual([]);
  });
});
