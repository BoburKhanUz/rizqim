// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'checks2.g.dart';

@JsonSerializable()
class Checks2 {
  const Checks2({required this.balanced});

  factory Checks2.fromJson(Map<String, Object?> json) =>
      _$Checks2FromJson(json);

  final bool balanced;

  Map<String, Object?> toJson() => _$Checks2ToJson(this);
}
