// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'user.dart';
import 'store.dart';
import 'deletion6.dart';

part 'data467.g.dart';

@JsonSerializable()
class Data467 {
  const Data467({
    required this.user,
    required this.store,
    required this.smsVerificationRequired,
    this.deletion,
  });

  factory Data467.fromJson(Map<String, Object?> json) =>
      _$Data467FromJson(json);

  final User user;
  final Store? store;
  @JsonKey(name: 'sms_verification_required')
  final bool smsVerificationRequired;
  final Deletion6? deletion;

  Map<String, Object?> toJson() => _$Data467ToJson(this);
}
