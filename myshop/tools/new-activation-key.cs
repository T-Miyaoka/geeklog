// dotnet run genkey.cs -- <site data dir> <public key file>
// Creates the ECDSA P-256 activation signing key in <data>\myshop (never overwrites) and writes the public key.
using System.Security.Cryptography;
if (args.Length != 2) { Console.Error.WriteLine("usage: <data dir> <public key file>"); return 2; }
string dir = Path.Combine(args[0], "myshop");
string privatePath = Path.Combine(dir, "activation-signing-key.pem");
if (File.Exists(privatePath)) { Console.Error.WriteLine("EXISTS " + privatePath); return 3; }
Directory.CreateDirectory(dir);
using var key = ECDsa.Create(ECCurve.NamedCurves.nistP256);
using (var stream = new FileStream(privatePath, FileMode.CreateNew, FileAccess.Write))
using (var writer = new StreamWriter(stream)) writer.Write(key.ExportPkcs8PrivateKeyPem());
File.WriteAllText(args[1], key.ExportSubjectPublicKeyInfoPem());
Console.WriteLine("CREATED " + privatePath);
Console.WriteLine(File.ReadAllText(args[1]));
return 0;
