// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'complimentary2.g.dart';

@JsonSerializable()
class Complimentary2 {
  const Complimentary2({required this.count, required this.amount});

  factory Complimentary2.fromJson(Map<String, Object?> json) =>
      _$Complimentary2FromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$Complimentary2ToJson(this);
}
