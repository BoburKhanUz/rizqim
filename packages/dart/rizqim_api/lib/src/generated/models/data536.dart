// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'user.dart';
import 'store.dart';
import 'deletion6.dart';

part 'data536.g.dart';

@JsonSerializable()
class Data536 {
  const Data536({
    required this.user,
    required this.store,
    required this.smsVerificationRequired,
    this.deletion,
    this.accountDeletion,
  });

  factory Data536.fromJson(Map<String, Object?> json) =>
      _$Data536FromJson(json);

  final User user;
  final Store? store;
  @JsonKey(name: 'sms_verification_required')
  final bool smsVerificationRequired;
  final Deletion6? deletion;
  @JsonKey(name: 'account_deletion')
  final bool? accountDeletion;

  Map<String, Object?> toJson() => _$Data536ToJson(this);
}
