// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'lines7.dart';

part 'wallet.g.dart';

@JsonSerializable()
class Wallet {
  const Wallet({
    required this.opening,
    required this.closing,
    required this.movement,
    required this.rowsCount,
    required this.lines,
  });

  factory Wallet.fromJson(Map<String, Object?> json) => _$WalletFromJson(json);

  final String opening;
  final String closing;
  final String movement;
  @JsonKey(name: 'rows_count')
  final int rowsCount;
  final List<Lines7> lines;

  Map<String, Object?> toJson() => _$WalletToJson(this);
}
