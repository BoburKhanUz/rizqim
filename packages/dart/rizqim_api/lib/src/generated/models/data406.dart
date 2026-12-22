// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'user.dart';
import 'store.dart';

part 'data406.g.dart';

@JsonSerializable()
class Data406 {
  const Data406({
    required this.user,
    required this.store,
    required this.smsVerificationRequired,
  });

  factory Data406.fromJson(Map<String, Object?> json) =>
      _$Data406FromJson(json);

  final User user;
  final Store? store;
  @JsonKey(name: 'sms_verification_required')
  final bool smsVerificationRequired;

  Map<String, Object?> toJson() => _$Data406ToJson(this);
}
