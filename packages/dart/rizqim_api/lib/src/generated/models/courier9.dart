// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'courier9.g.dart';

@JsonSerializable()
class Courier9 {
  const Courier9({required this.firstName});

  factory Courier9.fromJson(Map<String, Object?> json) =>
      _$Courier9FromJson(json);

  @JsonKey(name: 'first_name')
  final String firstName;

  Map<String, Object?> toJson() => _$Courier9ToJson(this);
}
