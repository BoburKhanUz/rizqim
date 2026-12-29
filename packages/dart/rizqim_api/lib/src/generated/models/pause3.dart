// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'pause3.g.dart';

@JsonSerializable()
class Pause3 {
  const Pause3({required this.until});

  factory Pause3.fromJson(Map<String, Object?> json) => _$Pause3FromJson(json);

  final String until;

  Map<String, Object?> toJson() => _$Pause3ToJson(this);
}
