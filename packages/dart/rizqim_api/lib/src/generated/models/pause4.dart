// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'pause4.g.dart';

@JsonSerializable()
class Pause4 {
  const Pause4({required this.until});

  factory Pause4.fromJson(Map<String, Object?> json) => _$Pause4FromJson(json);

  final String until;

  Map<String, Object?> toJson() => _$Pause4ToJson(this);
}
