// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'sms_phones2.dart';

part 'data346.g.dart';

@JsonSerializable()
class Data346 {
  const Data346({
    required this.branchId,
    required this.smsEnabled,
    required this.smsPhones,
    required this.maxSmsPhones,
  });

  factory Data346.fromJson(Map<String, Object?> json) =>
      _$Data346FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'sms_enabled')
  final bool smsEnabled;
  @JsonKey(name: 'sms_phones')
  final List<SmsPhones2> smsPhones;
  @JsonKey(name: 'max_sms_phones')
  final int maxSmsPhones;

  Map<String, Object?> toJson() => _$Data346ToJson(this);
}
