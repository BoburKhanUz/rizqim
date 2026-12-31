// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'paper5.g.dart';

@JsonSerializable()
class Paper5 {
  const Paper5({this.number, this.date, this.supplier});

  factory Paper5.fromJson(Map<String, Object?> json) => _$Paper5FromJson(json);

  final String? number;
  final DateTime? date;
  final String? supplier;

  Map<String, Object?> toJson() => _$Paper5ToJson(this);
}
