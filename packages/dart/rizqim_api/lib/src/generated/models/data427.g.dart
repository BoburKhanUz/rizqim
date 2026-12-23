// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data427.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data427 _$Data427FromJson(Map<String, dynamic> json) => Data427(
  branchId: (json['branch_id'] as num).toInt(),
  date: json['date'] as String,
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries13.fromJson(e as Map<String, dynamic>))
      .toList(),
  summary: Summary20.fromJson(json['summary'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data427ToJson(Data427 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'date': instance.date,
  'entries': instance.entries,
  'summary': instance.summary,
};
