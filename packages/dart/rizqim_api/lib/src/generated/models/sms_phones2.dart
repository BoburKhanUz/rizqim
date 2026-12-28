// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'sms_phones2.g.dart';

@JsonSerializable()
class SmsPhones2 {
  const SmsPhones2({
    required this.n,
    required this.phone,
    required this.verifiedAt,
  });

  factory SmsPhones2.fromJson(Map<String, Object?> json) =>
      _$SmsPhones2FromJson(json);

  final int n;
  final String phone;
  @JsonKey(name: 'verified_at')
  final String verifiedAt;

  Map<String, Object?> toJson() => _$SmsPhones2ToJson(this);
}
