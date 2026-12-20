// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'user.dart';
import 'store.dart';

part 'data388.g.dart';

@JsonSerializable()
class Data388 {
  const Data388({
    required this.user,
    required this.store,
    required this.smsVerificationRequired,
  });

  factory Data388.fromJson(Map<String, Object?> json) =>
      _$Data388FromJson(json);

  final User user;
  final Store? store;
  @JsonKey(name: 'sms_verification_required')
  final bool smsVerificationRequired;

  Map<String, Object?> toJson() => _$Data388ToJson(this);
}
