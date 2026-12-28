// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'pause5.g.dart';

@JsonSerializable()
class Pause5 {
  const Pause5({required this.until});

  factory Pause5.fromJson(Map<String, Object?> json) => _$Pause5FromJson(json);

  final String until;

  Map<String, Object?> toJson() => _$Pause5ToJson(this);
}
