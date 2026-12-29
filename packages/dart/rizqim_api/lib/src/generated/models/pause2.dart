// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'pause2.g.dart';

@JsonSerializable()
class Pause2 {
  const Pause2({required this.until});

  factory Pause2.fromJson(Map<String, Object?> json) => _$Pause2FromJson(json);

  final String until;

  Map<String, Object?> toJson() => _$Pause2ToJson(this);
}
