// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'checks11.g.dart';

@JsonSerializable()
class Checks11 {
  const Checks11({required this.balanced});

  factory Checks11.fromJson(Map<String, Object?> json) =>
      _$Checks11FromJson(json);

  final bool balanced;

  Map<String, Object?> toJson() => _$Checks11ToJson(this);
}
