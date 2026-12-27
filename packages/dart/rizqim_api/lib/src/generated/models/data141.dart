// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'user.dart';

part 'data141.g.dart';

@JsonSerializable()
class Data141 {
  const Data141({required this.employee, required this.inviteLink});

  factory Data141.fromJson(Map<String, Object?> json) =>
      _$Data141FromJson(json);

  final User employee;
  @JsonKey(name: 'invite_link')
  final String inviteLink;

  Map<String, Object?> toJson() => _$Data141ToJson(this);
}
