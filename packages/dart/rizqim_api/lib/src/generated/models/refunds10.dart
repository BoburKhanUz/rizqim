// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'by_method11.dart';

part 'refunds10.g.dart';

@JsonSerializable()
class Refunds10 {
  const Refunds10({
    required this.count,
    required this.amount,
    required this.byMethod,
  });

  factory Refunds10.fromJson(Map<String, Object?> json) =>
      _$Refunds10FromJson(json);

  final int count;
  final String amount;
  @JsonKey(name: 'by_method')
  final List<ByMethod11> byMethod;

  Map<String, Object?> toJson() => _$Refunds10ToJson(this);
}
