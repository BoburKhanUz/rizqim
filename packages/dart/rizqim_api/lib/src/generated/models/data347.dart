// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'sms_phones2.dart';

part 'data347.g.dart';

@JsonSerializable()
class Data347 {
  const Data347({
    required this.branchId,
    required this.smsEnabled,
    required this.smsPhones,
    required this.maxSmsPhones,
  });

  factory Data347.fromJson(Map<String, Object?> json) =>
      _$Data347FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'sms_enabled')
  final bool smsEnabled;
  @JsonKey(name: 'sms_phones')
  final List<SmsPhones2> smsPhones;
  @JsonKey(name: 'max_sms_phones')
  final int maxSmsPhones;

  Map<String, Object?> toJson() => _$Data347ToJson(this);
}
