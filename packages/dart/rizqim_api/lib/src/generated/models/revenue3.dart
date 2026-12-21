// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'revenue3.g.dart';

@JsonSerializable()
class Revenue3 {
  const Revenue3({required this.absolute, required this.percent});

  factory Revenue3.fromJson(Map<String, Object?> json) =>
      _$Revenue3FromJson(json);

  final String absolute;
  final int? percent;

  Map<String, Object?> toJson() => _$Revenue3ToJson(this);
}
