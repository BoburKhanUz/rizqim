// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data404.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data404 _$Data404FromJson(Map<String, dynamic> json) => Data404(
  branchId: (json['branch_id'] as num).toInt(),
  date: json['date'] as String,
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries13.fromJson(e as Map<String, dynamic>))
      .toList(),
  summary: Summary19.fromJson(json['summary'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data404ToJson(Data404 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'date': instance.date,
  'entries': instance.entries,
  'summary': instance.summary,
};
