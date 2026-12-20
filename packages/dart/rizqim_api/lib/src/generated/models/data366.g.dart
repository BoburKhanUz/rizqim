// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data366.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data366 _$Data366FromJson(Map<String, dynamic> json) => Data366(
  branchId: (json['branch_id'] as num).toInt(),
  date: json['date'] as String,
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries13.fromJson(e as Map<String, dynamic>))
      .toList(),
  summary: Summary14.fromJson(json['summary'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data366ToJson(Data366 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'date': instance.date,
  'entries': instance.entries,
  'summary': instance.summary,
};
