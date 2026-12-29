// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'pause6.g.dart';

@JsonSerializable()
class Pause6 {
  const Pause6({required this.until});

  factory Pause6.fromJson(Map<String, Object?> json) => _$Pause6FromJson(json);

  final String until;

  Map<String, Object?> toJson() => _$Pause6ToJson(this);
}
