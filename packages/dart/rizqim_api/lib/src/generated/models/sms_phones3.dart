// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'sms_phones3.g.dart';

@JsonSerializable()
class SmsPhones3 {
  const SmsPhones3({
    required this.n,
    required this.phone,
    required this.verifiedAt,
  });

  factory SmsPhones3.fromJson(Map<String, Object?> json) =>
      _$SmsPhones3FromJson(json);

  final int n;
  final String phone;
  @JsonKey(name: 'verified_at')
  final String verifiedAt;

  Map<String, Object?> toJson() => _$SmsPhones3ToJson(this);
}
