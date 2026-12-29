// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'earlier.dart';

part 'refunds3.g.dart';

@JsonSerializable()
class Refunds3 {
  const Refunds3({
    required this.count,
    required this.amount,
    required this.takenAgain,
    required this.earlier,
  });

  factory Refunds3.fromJson(Map<String, Object?> json) =>
      _$Refunds3FromJson(json);

  final int count;
  final String amount;
  @JsonKey(name: 'taken_again')
  final String takenAgain;
  final Earlier earlier;

  Map<String, Object?> toJson() => _$Refunds3ToJson(this);
}
