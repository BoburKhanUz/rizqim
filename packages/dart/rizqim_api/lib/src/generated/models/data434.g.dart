// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data434.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data434 _$Data434FromJson(Map<String, dynamic> json) => Data434(
  branchId: (json['branch_id'] as num).toInt(),
  date: json['date'] as String,
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries13.fromJson(e as Map<String, dynamic>))
      .toList(),
  summary: Summary20.fromJson(json['summary'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data434ToJson(Data434 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'date': instance.date,
  'entries': instance.entries,
  'summary': instance.summary,
};
