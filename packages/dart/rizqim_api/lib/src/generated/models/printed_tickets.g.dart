// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'printed_tickets.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PrintedTickets _$PrintedTicketsFromJson(Map<String, dynamic> json) =>
    PrintedTickets(
      opId: json['op_id'] as String?,
      stations: (json['stations'] as List<dynamic>?)
          ?.map((e) => (e as num?)?.toInt())
          .toList(),
    );

Map<String, dynamic> _$PrintedTicketsToJson(PrintedTickets instance) =>
    <String, dynamic>{'op_id': instance.opId, 'stations': instance.stations};
