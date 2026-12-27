// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'complimentary5.g.dart';

@JsonSerializable()
class Complimentary5 {
  const Complimentary5({required this.count, required this.amount});

  factory Complimentary5.fromJson(Map<String, Object?> json) =>
      _$Complimentary5FromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$Complimentary5ToJson(this);
}
