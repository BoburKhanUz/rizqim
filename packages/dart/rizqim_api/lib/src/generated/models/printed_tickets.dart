// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'printed_tickets.g.dart';

@JsonSerializable()
class PrintedTickets {
  const PrintedTickets({this.opId, this.stations});

  factory PrintedTickets.fromJson(Map<String, Object?> json) =>
      _$PrintedTicketsFromJson(json);

  /// The operation.
  @JsonKey(name: 'op_id')
  final String? opId;

  /// The stations whose tickets came out of its printers (null: the dishes without a station).
  final List<int?>? stations;

  Map<String, Object?> toJson() => _$PrintedTicketsToJson(this);
}
