// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'staff16.dart';

part 'data342.g.dart';

@JsonSerializable()
class Data342 {
  const Data342({required this.staff, required this.inviteLink});

  factory Data342.fromJson(Map<String, Object?> json) =>
      _$Data342FromJson(json);

  final Staff16 staff;
  @JsonKey(name: 'invite_link')
  final String inviteLink;

  Map<String, Object?> toJson() => _$Data342ToJson(this);
}
