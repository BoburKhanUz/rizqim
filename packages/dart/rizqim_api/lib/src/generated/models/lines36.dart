// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'box11.dart';
import 'ingredient7.dart';
import 'new_value6.dart';
import 'stock_row_unit.dart';
import 'units5.dart';
import 'stock_line_mark.dart';
import 'options12.dart';
import 'stock_line_ask.dart';
import 'pack5.dart';
import 'stock_line_out.dart';

part 'lines36.g.dart';

@JsonSerializable()
class Lines36 {
  const Lines36({
    required this.key,
    required this.photo,
    required this.box,
    required this.printed,
    required this.printedPack,
    required this.ingredient,
    required this.newValue,
    required this.quantity,
    required this.unit,
    required this.unitLabel,
    required this.units,
    required this.amount,
    required this.unitPrice,
    required this.lastPrice,
    required this.marks,
    required this.options,
    required this.ask,
    required this.pack,
    required this.leaveOut,
  });

  factory Lines36.fromJson(Map<String, Object?> json) =>
      _$Lines36FromJson(json);

  final String key;
  final int photo;
  final Box11? box;
  final String printed;
  @JsonKey(name: 'printed_pack')
  final String? printedPack;
  final Ingredient7? ingredient;

  /// The name has been replaced because it contains a keyword. Original name: `new`.
  /// The name has been replaced because it contains a keyword. Original name: `new`.
  /// The name has been replaced because it contains a keyword. Original name: `new`.
  @JsonKey(name: 'new')
  final NewValue6? newValue;
  final String? quantity;
  final StockRowUnit unit;
  @JsonKey(name: 'unit_label')
  final String unitLabel;
  final List<Units5> units;
  final String? amount;
  @JsonKey(name: 'unit_price')
  final String? unitPrice;
  @JsonKey(name: 'last_price')
  final String? lastPrice;
  final List<StockLineMark> marks;
  final List<Options12> options;
  final StockLineAsk? ask;
  final Pack5? pack;
  @JsonKey(name: 'leave_out')
  final StockLineOut? leaveOut;

  Map<String, Object?> toJson() => _$Lines36ToJson(this);
}
