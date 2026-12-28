// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'sms_phones4.g.dart';

@JsonSerializable()
class SmsPhones4 {
  const SmsPhones4({
    required this.n,
    required this.phone,
    required this.verifiedAt,
  });

  factory SmsPhones4.fromJson(Map<String, Object?> json) =>
      _$SmsPhones4FromJson(json);

  final int n;
  final String phone;
  @JsonKey(name: 'verified_at')
  final String verifiedAt;

  Map<String, Object?> toJson() => _$SmsPhones4ToJson(this);
}
