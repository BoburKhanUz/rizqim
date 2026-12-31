// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'box12.dart';
import 'ingredient8.dart';
import 'new_value7.dart';
import 'stock_row_unit.dart';
import 'units6.dart';
import 'stock_line_mark.dart';
import 'options13.dart';
import 'stock_line_ask.dart';
import 'pack6.dart';
import 'stock_line_out.dart';

part 'lines37.g.dart';

@JsonSerializable()
class Lines37 {
  const Lines37({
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

  factory Lines37.fromJson(Map<String, Object?> json) =>
      _$Lines37FromJson(json);

  final String key;
  final int photo;
  final Box12? box;
  final String printed;
  @JsonKey(name: 'printed_pack')
  final String? printedPack;
  final Ingredient8? ingredient;

  /// The name has been replaced because it contains a keyword. Original name: `new`.
  /// The name has been replaced because it contains a keyword. Original name: `new`.
  /// The name has been replaced because it contains a keyword. Original name: `new`.
  @JsonKey(name: 'new')
  final NewValue7? newValue;
  final String? quantity;
  final StockRowUnit unit;
  @JsonKey(name: 'unit_label')
  final String unitLabel;
  final List<Units6> units;
  final String? amount;
  @JsonKey(name: 'unit_price')
  final String? unitPrice;
  @JsonKey(name: 'last_price')
  final String? lastPrice;
  final List<StockLineMark> marks;
  final List<Options13> options;
  final StockLineAsk? ask;
  final Pack6? pack;
  @JsonKey(name: 'leave_out')
  final StockLineOut? leaveOut;

  Map<String, Object?> toJson() => _$Lines37ToJson(this);
}
