// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'complimentary3.g.dart';

@JsonSerializable()
class Complimentary3 {
  const Complimentary3({required this.count, required this.amount});

  factory Complimentary3.fromJson(Map<String, Object?> json) =>
      _$Complimentary3FromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$Complimentary3ToJson(this);
}
