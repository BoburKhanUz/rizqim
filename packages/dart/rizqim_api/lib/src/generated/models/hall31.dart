// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'hall31.g.dart';

@JsonSerializable()
class Hall31 {
  const Hall31({required this.id, required this.name});

  factory Hall31.fromJson(Map<String, Object?> json) => _$Hall31FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$Hall31ToJson(this);
}
