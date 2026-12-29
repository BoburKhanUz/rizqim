// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'sms_phones4.dart';

part 'data349.g.dart';

@JsonSerializable()
class Data349 {
  const Data349({
    required this.branchId,
    required this.smsEnabled,
    required this.smsPhones,
    required this.maxSmsPhones,
  });

  factory Data349.fromJson(Map<String, Object?> json) =>
      _$Data349FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'sms_enabled')
  final bool smsEnabled;
  @JsonKey(name: 'sms_phones')
  final List<SmsPhones4> smsPhones;
  @JsonKey(name: 'max_sms_phones')
  final int maxSmsPhones;

  Map<String, Object?> toJson() => _$Data349ToJson(this);
}
