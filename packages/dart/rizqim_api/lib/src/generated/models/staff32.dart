// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'staff32.g.dart';

@JsonSerializable()
class Staff32 {
  const Staff32({
    required this.id,
    required this.name,
    required this.role,
    required this.photoUrl,
  });

  factory Staff32.fromJson(Map<String, Object?> json) =>
      _$Staff32FromJson(json);

  final int id;
  final String name;
  final String role;
  @JsonKey(name: 'photo_url')
  final String? photoUrl;

  Map<String, Object?> toJson() => _$Staff32ToJson(this);
}
