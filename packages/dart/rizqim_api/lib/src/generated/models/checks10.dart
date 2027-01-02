// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'checks10.g.dart';

@JsonSerializable()
class Checks10 {
  const Checks10({required this.status});

  factory Checks10.fromJson(Map<String, Object?> json) =>
      _$Checks10FromJson(json);

  final String status;

  Map<String, Object?> toJson() => _$Checks10ToJson(this);
}
