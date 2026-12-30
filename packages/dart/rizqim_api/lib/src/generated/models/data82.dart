// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'user.dart';

part 'data82.g.dart';

@JsonSerializable()
class Data82 {
  const Data82({required this.user});

  factory Data82.fromJson(Map<String, Object?> json) => _$Data82FromJson(json);

  final User user;

  Map<String, Object?> toJson() => _$Data82ToJson(this);
}
