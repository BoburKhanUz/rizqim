// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'lines48.g.dart';

@JsonSerializable()
class Lines48 {
  const Lines48({
    required this.uuid,
    required this.kind,
    required this.name,
    required this.unitPrice,
    required this.quantity,
    required this.persons,
    required this.amount,
  });

  factory Lines48.fromJson(Map<String, Object?> json) =>
      _$Lines48FromJson(json);

  final String uuid;
  final String kind;
  final String name;
  @JsonKey(name: 'unit_price')
  final String unitPrice;
  final String quantity;
  final int? persons;
  final String amount;

  Map<String, Object?> toJson() => _$Lines48ToJson(this);
}
