// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'user.dart';
import 'store.dart';

part 'data405.g.dart';

@JsonSerializable()
class Data405 {
  const Data405({
    required this.user,
    required this.store,
    required this.smsVerificationRequired,
  });

  factory Data405.fromJson(Map<String, Object?> json) =>
      _$Data405FromJson(json);

  final User user;
  final Store? store;
  @JsonKey(name: 'sms_verification_required')
  final bool smsVerificationRequired;

  Map<String, Object?> toJson() => _$Data405ToJson(this);
}
