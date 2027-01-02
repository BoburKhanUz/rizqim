// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'user.dart';

part 'data83.g.dart';

@JsonSerializable()
class Data83 {
  const Data83({required this.user});

  factory Data83.fromJson(Map<String, Object?> json) => _$Data83FromJson(json);

  final User user;

  Map<String, Object?> toJson() => _$Data83ToJson(this);
}
